<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\SacRole;
use App\Models\StaffDocument;
use App\Models\User;
use App\Notifications\StaffDocumentPublished;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\PdfReader;
use Tests\TestCase;

class StaffDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $staff;

    private User $otherStaff;

    private User $student;

    private User $administrator;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->founder = $this->employee(Person::ROLE_FOUNDER, 'Founder');
        $this->staff = $this->employee(Person::ROLE_STAFF, 'Teacher');
        $this->otherStaff = $this->employee(Person::ROLE_STAFF, 'Other');
        $this->student = $this->employee(Person::ROLE_STUDENT, 'Student');
        $this->administrator = $this->employee(Person::ROLE_ADMIN, 'Administrator');
        $this->accountant = $this->employee(Person::ROLE_ACCOUNTANT, 'Accountant');
    }

    private function employee(string $code, string $name): User
    {
        $role = SacRole::firstOrCreate(['code' => $code], ['name' => $code, 'order' => 1]);
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        Person::create([
            'user_id' => $user->id,
            'sac_role_id' => $role->id,
            'first_name' => $name,
            'last_name' => 'Employee',
        ]);

        return $user;
    }

    private function login(User $user): static
    {
        return $this->actingAs($user, config('backpack.base.guard'));
    }

    private function samplePdf(string ...$pages): string
    {
        $pdf = new \FPDF;
        $pdf->SetCompression(false);
        $pdf->SetFont('Arial', '', 12);
        foreach ($pages as $index => $page) {
            $pdf->AddPage($index === 1 ? 'L' : 'P');
            $pdf->Cell(100, 10, $page);
        }

        return $pdf->Output('S');
    }

    public function test_founder_can_create_publish_and_staff_can_download_a_branded_document(): void
    {
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'person_id' => $this->staff->person->id,
            'title' => 'Employment Contract',
            'document_type' => 'contract',
            'body' => "Dear Teacher Employee,\nWe are pleased to offer you employment.",
            'requires_staff_signature' => '1',
        ])->assertRedirect();

        $document = StaffDocument::firstOrFail();
        $preview = $this->get(route('staff-documents.preview', $document));
        $preview->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $preview->getContent());

        $this->post(route('staff-documents.publish', $document))->assertRedirect();
        $this->assertNotNull($document->fresh()->published_at);
        Notification::assertSentTo($this->staff, StaffDocumentPublished::class);

        $this->login($this->staff)->get(route('staff-documents.mine'))
            ->assertOk()
            ->assertSee('Employment Contract');
        $response = $this->get(route('staff-documents.download', $document));
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_only_founder_can_manage_documents_and_staff_cannot_access_another_persons_or_unpublished_document(): void
    {
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'person_id' => $this->staff->person->id,
            'title' => 'Query Letter',
            'document_type' => 'query',
            'body' => 'Please respond to the matter discussed.',
        ])->assertRedirect();
        $document = StaffDocument::firstOrFail();

        $this->login($this->staff)->get(route('staff-documents.download', $document))->assertForbidden();
        $this->post(route('staff-documents.publish', $document))->assertForbidden();
        $this->login($this->otherStaff)->get(route('staff-documents.download', $document))->assertForbidden();
        $this->login($this->staff)->get(route('staff-documents.mine'))
            ->assertOk()
            ->assertDontSee('Query Letter');
        $this->login($this->student)->get(route('staff-documents.mine'))->assertForbidden();
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'person_id' => $this->student->person->id,
            'title' => 'Not allowed',
            'document_type' => 'other',
            'body' => 'Student recipients are excluded.',
        ])->assertSessionHasErrors('person_id');
        $this->login($this->otherStaff)->get(route('staff-documents.create'))->assertForbidden();
    }

    public function test_administrator_and_accountant_accounts_are_valid_recipients_but_students_and_founders_are_not(): void
    {
        $this->login($this->founder)->get(route('staff-documents.create'))
            ->assertOk()
            ->assertSee($this->administrator->email)
            ->assertSee($this->accountant->email)
            ->assertDontSee($this->student->email)
            ->assertDontSee($this->founder->email);

        $this->post(route('staff-documents.store'), [
            'person_id' => $this->founder->person->id,
            'title' => 'Founder document',
            'document_type' => 'other',
            'body' => 'Founders are not document recipients.',
        ])->assertSessionHasErrors('person_id');
    }

    public function test_founder_can_create_edit_preview_and_download_a_proposal_without_a_recipient(): void
    {
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'title' => 'Training Proposal',
            'document_type' => 'proposal',
            'body' => "Submitted to: __________\n1. Introduction\nTraining details.",
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff-documents.index'));

        $document = StaffDocument::firstOrFail();
        $this->assertNull($document->person_id);
        $this->assertSame('Proposal', $document->type_label);
        $this->get(route('staff-documents.edit', $document))
            ->assertOk()
            ->assertSee('<select class="form-select" id="person_id" name="person_id" >', false)
            ->assertSee('recipient.required = !isProposal;', false);

        $this->put(route('staff-documents.update', $document), [
            'person_id' => '',
            'title' => 'Updated Training Proposal',
            'document_type' => 'proposal',
            'body' => 'Updated proposal details.',
        ])->assertSessionHasNoErrors()->assertRedirect(route('staff-documents.index'));
        $this->assertNull($document->fresh()->person_id);
        $this->get(route('staff-documents.preview', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('staff-documents.index'))
            ->assertSee('No recipient')->assertSee('Proposal')
            ->assertSee(route('staff-documents.preview', $document))
            ->assertSee(route('staff-documents.edit', $document))
            ->assertSee(route('staff-documents.download', $document))
            ->assertDontSee(route('staff-documents.publish', $document));

        $html = view('staff-documents.pdf', [
            'document' => $document->fresh(),
            'branding' => ['logo' => null, 'name' => 'Academy', 'address' => null, 'phone' => null, 'email' => null, 'website' => null, 'signature' => null, 'ceo_name' => null],
            'documentDate' => now(),
        ])->render();
        $this->assertStringNotContainsString('<strong>To:</strong>', $html);
        $this->assertStringContainsString('Updated proposal details.', $html);

        $this->post(route('staff-documents.publish', $document))->assertStatus(422);
        $this->assertNull($document->fresh()->published_at);
        Notification::assertNothingSent();
        $this->get(route('staff-documents.download', $document))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="updated-training-proposal.pdf"');
        $this->login($this->staff)->get(route('staff-documents.download', $document))->assertForbidden();
    }

    public function test_non_proposals_still_require_a_recipient_when_creating_or_updating(): void
    {
        $data = ['title' => 'Letter', 'document_type' => 'contract', 'body' => 'Letter content.'];
        $this->login($this->founder)->post(route('staff-documents.store'), $data)->assertSessionHasErrors('person_id');

        $this->post(route('staff-documents.store'), array_merge($data, ['document_type' => 'proposal']))
            ->assertSessionHasNoErrors();
        $document = StaffDocument::firstOrFail();
        $this->put(route('staff-documents.update', $document), $data)->assertSessionHasErrors('person_id');
        $this->assertSame('proposal', $document->fresh()->document_type);

        $this->put(route('staff-documents.update', $document), array_merge($data, [
            'person_id' => $this->staff->person->id,
        ]))->assertSessionHasNoErrors();
        $this->assertSame('contract', $document->fresh()->document_type);
        $this->assertEquals($this->staff->person->id, $document->fresh()->person_id);

        $this->put(route('staff-documents.update', $document), array_merge($data, [
            'document_type' => 'proposal',
            'person_id' => '',
        ]))->assertSessionHasNoErrors();
        $this->assertNull($document->fresh()->person_id);
    }

    public function test_existing_published_proposal_without_recipient_remains_downloadable_and_locked(): void
    {
        $document = StaffDocument::create([
            'created_by' => $this->founder->id,
            'title' => 'Previously published proposal',
            'document_type' => 'proposal',
            'body' => 'Proposal content.',
            'published_at' => now(),
        ]);
        $this->login($this->founder)->get(route('staff-documents.index'))
            ->assertOk()
            ->assertSee(route('staff-documents.download', $document))
            ->assertDontSee(route('staff-documents.edit', $document))
            ->assertDontSee(route('staff-documents.publish', $document));
        $this->get(route('staff-documents.download', $document))->assertOk();
        $this->get(route('staff-documents.edit', $document))->assertStatus(409);
    }

    public function test_proposals_with_a_recipient_validate_and_notify_that_recipient(): void
    {
        $data = ['title' => 'Proposal', 'document_type' => 'proposal', 'body' => 'Proposal content.'];
        $this->login($this->founder)->post(route('staff-documents.store'), array_merge($data, [
            'person_id' => $this->student->person->id,
        ]))->assertSessionHasErrors('person_id');

        $this->post(route('staff-documents.store'), array_merge($data, [
            'person_id' => $this->staff->person->id,
        ]))->assertSessionHasNoErrors();
        $document = StaffDocument::firstOrFail();
        $this->get(route('staff-documents.index'))
            ->assertSee(route('staff-documents.publish', $document))
            ->assertDontSee(route('staff-documents.download', $document));
        $this->post(route('staff-documents.publish', $document))
            ->assertSessionHas('success', 'Document published and the recipient was notified.');
        Notification::assertSentTo($this->staff, StaffDocumentPublished::class);
        $this->login($this->staff)->get(route('staff-documents.download', $document))->assertOk();
    }

    public function test_proposal_with_an_unlinked_recipient_cannot_be_published(): void
    {
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'person_id' => $this->staff->person->id,
            'title' => 'Proposal',
            'document_type' => 'proposal',
            'body' => 'Proposal content.',
        ])->assertSessionHasNoErrors();
        $document = StaffDocument::firstOrFail();
        $this->staff->person->update(['user_id' => null]);

        $this->post(route('staff-documents.publish', $document))->assertStatus(422);
        $this->assertNull($document->fresh()->published_at);
        Notification::assertNothingSent();
    }

    public function test_formatted_proposal_preserves_lists_and_tables_and_removes_unsafe_markup(): void
    {
        $html = '<h2>Objectives</h2><ul><li><strong>Training</strong></li></ul><table><tr><td>Budget</td><td>300</td></tr></table><img src="https://example.test/x" onerror="alert(1)"><script>alert(1)</script>';
        $this->login($this->founder)->postJson(route('staff-documents.sanitize'), ['html' => $html])
            ->assertOk()->assertJsonMissing(['html' => $html]);
        $this->post(route('staff-documents.store'), [
            'title' => 'Formatted proposal',
            'document_type' => 'proposal',
            'body_source' => 'text',
            'body_format' => 'html',
            'body' => $html,
        ])->assertSessionHasNoErrors();

        $document = StaffDocument::firstOrFail();
        $this->assertSame('html', $document->body_format);
        $this->assertStringContainsString('<strong>Training</strong>', $document->body);
        $this->assertStringContainsString('<table>', $document->body);
        $this->assertStringNotContainsString('<script', $document->body);
        $this->assertStringNotContainsString('<img', $document->body);
        $this->get(route('staff-documents.edit', $document))
            ->assertOk()->assertSee('<strong>Training</strong>', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('staff-documents.preview', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_empty_formatted_content_and_formatted_non_proposals_are_rejected(): void
    {
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'title' => 'Empty',
            'document_type' => 'proposal',
            'body_format' => 'html',
            'body' => '<p>&nbsp;</p><script>only unsafe content</script>',
        ])->assertSessionHasErrors('body');
        $this->post(route('staff-documents.store'), [
            'title' => 'Contract',
            'person_id' => $this->staff->person->id,
            'document_type' => 'contract',
            'body_format' => 'html',
            'body' => '<p>Content</p>',
        ])->assertSessionHasErrors('body_format');
        $this->login($this->staff)->postJson(route('staff-documents.sanitize'), ['html' => '<p>Text</p>'])->assertForbidden();
    }

    public function test_uploaded_proposal_has_letterhead_on_every_page_and_is_private(): void
    {
        $contents = $this->samplePdf('First proposal page', 'Second proposal page');
        $this->login($this->founder)->post(route('staff-documents.store'), [
            'title' => 'Original proposal',
            'document_type' => 'proposal',
            'body_source' => 'pdf',
            'pdf_upload' => UploadedFile::fake()->createWithContent('proposal.pdf', $contents),
        ])->assertRedirect(route('staff-documents.index'))->assertSessionHasNoErrors();
        $document = StaffDocument::firstOrFail();
        Storage::disk('local')->assertExists($document->pdf_path);
        $preview = $this->get(route('staff-documents.preview', $document))->assertOk()->getContent();
        $this->assertNotSame($contents, $preview);
        $reader = new PdfReader(new PdfParser(StreamReader::createByString($preview)));
        $this->assertSame(2, $reader->getPageCount());
        $headerNames = [];
        foreach ([1, 2] as $page) {
            $renderedPage = $reader->getPage($page);
            $this->assertSame(2, preg_match_all('/\/(TPL\d+) Do/', $renderedPage->getContentStream(), $matches));
            $headerNames[] = $matches[1][0];
            $resources = PdfType::resolve(PdfDictionary::get($renderedPage->getPageDictionary(), 'Resources'), $reader->getParser());
            $objects = PdfType::resolve(PdfDictionary::get($resources, 'XObject'), $reader->getParser());
            $letterhead = PdfType::resolve(PdfDictionary::get($objects, $matches[1][0]), $reader->getParser());
            $this->assertInstanceOf(PdfStream::class, $letterhead);
            $this->assertNotEmpty($letterhead->getUnfilteredStream());
        }
        $this->assertSame($headerNames[0], $headerNames[1]);
        [$width, $height] = $reader->getPage(2)->getWidthAndHeight();
        $this->assertGreaterThan($height, $width);
        $this->assertStringContainsString('First proposal page', $preview);
        $this->assertStringContainsString('Second proposal page', $preview);
        $download = $this->get(route('staff-documents.download', $document))->assertOk()->getContent();
        $this->assertSame(2, (new PdfReader(new PdfParser(StreamReader::createByString($download))))->getPageCount());
        Notification::assertNothingSent();
        $this->login($this->staff)->get(route('staff-documents.download', $document))->assertForbidden();
    }

    public function test_uploaded_pdf_can_be_kept_or_replaced_and_requires_a_pdf(): void
    {
        $data = ['title' => 'Proposal', 'document_type' => 'proposal', 'body_source' => 'pdf'];
        $this->login($this->founder)->post(route('staff-documents.store'), $data)->assertSessionHasErrors('pdf_upload');
        $this->post(route('staff-documents.store'), array_merge($data, [
            'pdf_upload' => UploadedFile::fake()->createWithContent('bad.txt', 'Not a PDF'),
        ]))->assertSessionHasErrors('pdf_upload');
        $this->post(route('staff-documents.store'), array_merge($data, [
            'pdf_upload' => UploadedFile::fake()->createWithContent('broken.pdf', "%PDF-1.4\nNot a valid PDF\n%%EOF"),
        ]))->assertSessionHasErrors('pdf_upload');
        $this->post(route('staff-documents.store'), array_merge($data, [
            'pdf_upload' => UploadedFile::fake()->createWithContent('first.pdf', $this->samplePdf('First')),
        ]))->assertRedirect(route('staff-documents.index'))->assertSessionHasNoErrors();
        $document = StaffDocument::firstOrFail();
        $oldPath = $document->pdf_path;
        $this->put(route('staff-documents.update', $document), $data)->assertSessionHasNoErrors();
        $this->assertSame($oldPath, $document->fresh()->pdf_path);
        $this->put(route('staff-documents.update', $document), array_merge($data, [
            'pdf_upload' => UploadedFile::fake()->createWithContent('second.pdf', $this->samplePdf('Second')),
        ]))->assertSessionHasNoErrors();
        $this->assertNotSame($oldPath, $document->fresh()->pdf_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($document->fresh()->pdf_path);
    }

    public function test_letterhead_contact_lines_remain_aligned_with_a_logo(): void
    {
        $branding = [
            'logo' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=',
            'name' => 'School',
            'address' => 'School address',
            'phone' => '123456',
            'email' => 'school@example.test',
            'website' => 'https://example.test',
        ];
        $positions = [];
        $pdf = Pdf::loadView('staff-documents.pdf-letterhead', compact('branding'))->setPaper('a4');
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$positions) {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && str_starts_with($node->getAttribute('class'), 'contact-')) {
                    $positions[$node->getAttribute('class')] = $frame->get_position('x');
                }
            },
        ]]);
        $pdf->render();
        $this->assertCount(4, $positions);
        foreach (['contact-phone', 'contact-email', 'contact-website'] as $line) {
            $this->assertEqualsWithDelta($positions['contact-address'], $positions[$line], 0.1);
        }
    }

    public function test_formatted_list_paragraphs_do_not_add_extra_vertical_spacing(): void
    {
        $document = new StaffDocument([
            'title' => 'Proposal',
            'body_format' => 'html',
            'body' => '<ul><li><p>First item</p></li><li><p>Second item</p></li></ul>',
        ]);
        $branding = [
            'logo' => null, 'name' => 'School', 'address' => null, 'phone' => null,
            'email' => null, 'website' => null, 'signature' => null, 'ceo_name' => null,
        ];
        $documentDate = now();
        $positions = [];
        $pdf = Pdf::loadView('staff-documents.pdf', compact('document', 'branding', 'documentDate'))->setPaper('a4');
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$positions) {
                if ($frame->get_node()->nodeName === 'li') {
                    $positions[] = $frame->get_position('y');
                }
            },
        ]]);
        $pdf->render();
        $this->assertCount(2, $positions);
        $spacing = $positions[1] - $positions[0];
        $this->assertGreaterThan(0, $spacing);
        $this->assertLessThan(20, $spacing);
    }

    public function test_proposal_academy_sign_off_is_optional_and_independent_of_staff_signature(): void
    {
        $data = [
            'title' => 'Proposal',
            'document_type' => 'proposal',
            'body' => 'Proposal text.',
            'requires_staff_signature' => '1',
        ];
        $this->login($this->founder)->post(route('staff-documents.store'), $data)
            ->assertRedirect(route('staff-documents.index'))->assertSessionHasNoErrors();
        $document = StaffDocument::firstOrFail();
        $this->assertFalse($document->include_academy_signature);
        $branding = [
            'logo' => null, 'name' => 'School', 'address' => null, 'phone' => null,
            'email' => null, 'website' => null,
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=',
            'ceo_name' => 'Director',
        ];
        $documentDate = now();
        $render = fn () => view('staff-documents.pdf', [
            'document' => $document->fresh(),
            'branding' => $branding,
            'documentDate' => $documentDate,
        ])->render();
        $this->assertStringNotContainsString('class="signatures"', $render());
        $this->assertStringContainsString('Staff signature', $render());
        $edit = $this->get(route('staff-documents.edit', $document))
            ->assertOk()->assertSee('Include academy signature and sign-off');
        $form = new \DOMDocument;
        $this->assertTrue($form->loadHTML($edit->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $this->assertFalse($form->getElementById('include_academy_signature')->hasAttribute('checked'));

        $this->put(route('staff-documents.update', $document), array_merge($data, ['include_academy_signature' => '1']))
            ->assertRedirect(route('staff-documents.index'))->assertSessionHasNoErrors();
        $this->assertTrue($document->fresh()->include_academy_signature);
        $this->assertStringContainsString('class="academy-signature"', $render());
        $this->assertStringContainsString('class="signature-name">Director', $render());
        $edit = $this->get(route('staff-documents.edit', $document))->assertOk();
        $this->assertTrue($form->loadHTML($edit->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $this->assertTrue($form->getElementById('include_academy_signature')->hasAttribute('checked'));
        $this->get(route('staff-documents.preview', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->put(route('staff-documents.update', $document), array_merge($data, ['include_academy_signature' => '0']))
            ->assertSessionHasNoErrors();
        $this->assertFalse($document->fresh()->include_academy_signature);
        $this->assertStringNotContainsString('class="signatures"', $render());
    }

    public function test_migration_preserves_published_signatures_and_disables_them_for_proposal_drafts(): void
    {
        $base = [
            'created_by' => $this->founder->id,
            'title' => 'Document',
            'body' => 'Text',
        ];
        $draft = StaffDocument::create($base + ['document_type' => 'proposal']);
        $published = StaffDocument::create($base + ['document_type' => 'proposal', 'published_at' => now()]);
        $contract = StaffDocument::create($base + ['document_type' => 'contract', 'person_id' => $this->staff->person->id]);
        $migration = require database_path('migrations\\2026_12_21_020000_add_academy_signature_to_staff_documents.php');
        $migration->down();
        $migration->up();

        $this->assertFalse($draft->fresh()->include_academy_signature);
        $this->assertTrue($published->fresh()->include_academy_signature);
        $this->assertTrue($contract->fresh()->include_academy_signature);
    }
}
