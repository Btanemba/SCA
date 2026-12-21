<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Models\StaffDocument;
use App\Notifications\StaffDocumentPublished;
use App\Services\StaffDocumentContent;
use App\Services\StaffDocumentPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\FpdiException;

class StaffDocumentController extends Controller
{
    private function authorizeFounder(): void
    {
        abort_unless(backpack_user()?->person?->sacRole?->code === Person::ROLE_FOUNDER, 403);
    }

    private function people()
    {
        return Person::with('sacRole', 'user')
            ->whereNotNull('user_id')
            ->whereHas('sacRole', fn ($query) => $query->whereNotIn('code', [Person::ROLE_STUDENT, Person::ROLE_FOUNDER]))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    public function index()
    {
        $this->authorizeFounder();
        $documents = StaffDocument::with(['person.sacRole', 'creator.person', 'updater.person'])->latest()->paginate(20);

        return view('staff-documents.index', compact('documents'));
    }

    public function create()
    {
        $this->authorizeFounder();
        $people = $this->people();
        $document = new StaffDocument;

        return view('staff-documents.create', compact('people', 'document'));
    }

    public function store(Request $request)
    {
        $this->authorizeFounder();
        $this->saveDocument($request, new StaffDocument);

        return redirect()->route('staff-documents.index')->with('success', 'Document saved as a draft.');
    }

    public function edit(StaffDocument $document)
    {
        $this->authorizeFounder();
        abort_if((bool) $document->published_at, 409, 'Published documents cannot be edited.');
        $people = $this->people();

        return view('staff-documents.create', compact('people', 'document'));
    }

    public function update(Request $request, StaffDocument $document)
    {
        $this->authorizeFounder();
        abort_if((bool) $document->published_at, 409, 'Published documents cannot be edited.');
        $this->saveDocument($request, $document);

        return redirect()->route('staff-documents.index')->with('success', 'Draft updated.');
    }

    public function preview(StaffDocument $document, StaffDocumentPdf $pdf)
    {
        $this->authorizeFounder();

        return $this->pdfResponse($document, $pdf, true);
    }

    public function sanitize(Request $request, StaffDocumentContent $content)
    {
        $this->authorizeFounder();
        $data = $request->validate(['html' => ['required', 'string', 'max:500000']]);

        return response()->json(['html' => $content->sanitize($data['html'])]);
    }

    public function publish(StaffDocument $document, StaffDocumentPdf $pdf)
    {
        $this->authorizeFounder();
        abort_if((bool) $document->published_at, 409, 'This document has already been published.');
        abort_if(
            $document->document_type === 'proposal' && $document->person_id === null,
            422,
            'Proposals without a recipient can be downloaded without publishing.'
        );

        $document->loadMissing('person.user');
        abort_unless($document->person?->user, 422, 'The recipient no longer has a linked account.');
        $document->academy_snapshot = $pdf->snapshot();
        if ($document->pdf_path) {
            $this->renderUploadedPdf($document, $pdf);
        }
        $document->forceFill(['published_at' => now()])->save();
        Notification::send($document->person->user, new StaffDocumentPublished($document));

        return redirect()->route('staff-documents.index')->with('success', 'Document published and the recipient was notified.');
    }

    public function mine()
    {
        $person = backpack_user()?->person;
        abort_unless($person && $person->sacRole && $person->sacRole->code !== Person::ROLE_STUDENT, 403);

        $documents = StaffDocument::where('person_id', $person->id)
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->paginate(20);

        return view('staff-documents.mine', compact('documents'));
    }

    public function download(StaffDocument $document, StaffDocumentPdf $pdf)
    {
        $person = backpack_user()?->person;
        $isFounder = $person?->sacRole?->code === Person::ROLE_FOUNDER;
        $isRecipient = (bool) ($person && $person->sacRole && $person->sacRole->code !== Person::ROLE_STUDENT
            && $document->person_id === $person->id && $document->published_at);
        abort_unless($isFounder || $isRecipient, 403);
        abort_unless((bool) $document->published_at || $isFounder, 404);

        return $this->pdfResponse($document, $pdf, false);
    }

    private function saveDocument(Request $request, StaffDocument $document): void
    {
        $data = $this->validatedData($request, $document);
        $person = isset($data['person_id']) ? $this->recipient($data['person_id']) : null;
        $oldPath = $document->pdf_path;
        $newPath = null;
        if ($request->hasFile('pdf_upload')) {
            try {
                app(StaffDocumentPdf::class)->renderUploaded($document, $request->file('pdf_upload')->get());
            } catch (FpdiException $exception) {
                throw ValidationException::withMessages([
                    'pdf_upload' => 'This PDF cannot be processed. Upload an unencrypted PDF without compressed cross-reference streams (for example, export it as PDF 1.4).',
                ]);
            }
            $newPath = $request->file('pdf_upload')->store('staff-documents/uploads', 'local');
            if (! $newPath) {
                throw ValidationException::withMessages(['pdf_upload' => 'Unable to store the PDF. Please try again.']);
            }
        }

        try {
            $document->fill([
                'person_id' => $person?->id,
                'title' => $data['title'],
                'document_type' => $data['document_type'],
                'body' => $data['body'],
                'body_format' => $data['body_format'],
                'pdf_path' => $data['body_source'] === 'pdf' ? ($newPath ?? $oldPath) : null,
                'requires_staff_signature' => $request->boolean('requires_staff_signature'),
                'include_academy_signature' => $data['document_type'] !== 'proposal' || $request->boolean('include_academy_signature'),
            ]);
            if (! $document->exists) {
                $document->created_by = backpack_user()->id;
            }
            $document->save();
        } catch (\Throwable $exception) {
            if ($newPath && ! Storage::disk('local')->delete($newPath)) {
                Log::warning('Unable to remove an unsaved staff document PDF.', ['path' => $newPath]);
            }
            throw $exception;
        }

        if ($oldPath && $oldPath !== $document->pdf_path && ! Storage::disk('local')->delete($oldPath)) {
            Log::warning('Unable to remove a replaced staff document PDF.', ['path' => $oldPath]);
        }
    }

    private function validatedData(Request $request, StaffDocument $document): array
    {
        $data = $request->validate([
            'person_id' => [Rule::requiredIf($request->input('document_type') !== 'proposal'), 'nullable', 'integer', 'exists:persons,id'],
            'title' => ['required', 'string', 'max:255'],
            'document_type' => ['required', Rule::in(['contract', 'employment', 'query', 'proposal', 'other'])],
            'body_source' => ['sometimes', Rule::in(['text', 'pdf']), Rule::prohibitedIf($request->input('document_type') !== 'proposal' && $request->input('body_source') === 'pdf')],
            'pdf_upload' => [Rule::requiredIf($request->input('body_source') === 'pdf' && ! $document->pdf_path), Rule::prohibitedIf($request->input('body_source') !== 'pdf'), 'nullable', 'file', 'mimes:pdf', 'max:10240'],
            'body_format' => ['sometimes', Rule::in(['plain', 'html']), Rule::prohibitedIf($request->input('document_type') !== 'proposal' && $request->input('body_format') === 'html')],
            'body' => [Rule::requiredIf($request->input('body_source') !== 'pdf'), 'nullable', 'string', 'max:50000'],
            'requires_staff_signature' => ['sometimes', 'boolean'],
            'include_academy_signature' => ['sometimes', 'boolean'],
        ]);
        $data['body_source'] = $data['body_source'] ?? 'text';
        $data['body_format'] = $data['body_source'] === 'pdf' ? 'plain' : ($data['body_format'] ?? 'plain');
        $data['body'] = $data['body_source'] === 'pdf' ? '' : $data['body'];
        if ($data['body_format'] === 'html') {
            $data['body'] = app(StaffDocumentContent::class)->sanitize($data['body']);
            if (trim(html_entity_decode(strip_tags($data['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '') {
                throw ValidationException::withMessages(['body' => 'The document text is required.']);
            }
        }

        return $data;
    }

    private function recipient(int $personId): Person
    {
        $person = Person::with('sacRole', 'user')->findOrFail($personId);
        if (! $person->user || ! $person->sacRole || in_array($person->sacRole->code, [Person::ROLE_STUDENT, Person::ROLE_FOUNDER], true)) {
            throw ValidationException::withMessages([
                'person_id' => 'Choose an account with a linked login that is not a Student or Founder account.',
            ]);
        }

        return $person;
    }

    private function pdfResponse(StaffDocument $document, StaffDocumentPdf $pdf, bool $inline)
    {
        $filename = str($document->title)->slug('-')->limit(100, '')->append('.pdf');

        $contents = $document->pdf_path ? $this->renderUploadedPdf($document, $pdf) : $pdf->render($document);

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }

    private function renderUploadedPdf(StaffDocument $document, StaffDocumentPdf $pdf): string
    {
        abort_unless(Storage::disk('local')->exists($document->pdf_path), 422, 'The uploaded PDF is missing.');
        $original = Storage::disk('local')->get($document->pdf_path);
        abort_unless(is_string($original), 500, 'The uploaded PDF could not be read.');
        try {
            return $pdf->renderUploaded($document, $original);
        } catch (FpdiException $exception) {
            abort(422, 'This PDF cannot be processed. Upload an unencrypted PDF without compressed cross-reference streams (for example, export it as PDF 1.4).');
        }
    }
}
