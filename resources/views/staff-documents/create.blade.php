@extends('payroll.layout')

@section('payroll_content')
    <div class="mb-4">
        <a class="text-decoration-none" href="{{ route('staff-documents.index') }}"><i class="la la-arrow-left" aria-hidden="true"></i> Staff Documents</a>
        <h2 class="mt-3 mb-1">{{ $document->exists ? 'Edit draft' : 'Create a document' }}</h2>
        <p class="text-muted">Save a draft and preview the PDF. Publish documents to notify a recipient, or download proposals without one.</p>
    </div>

    @php
        $body = old('body', $document->body ?? '');
        $bodyFormat = old('body_format', $document->body_format ?: 'plain');
        $editorContent = $bodyFormat === 'html'
            ? app(\App\Services\StaffDocumentContent::class)->sanitize($body)
            : nl2br(e($body));
    @endphp
    <form method="post" enctype="multipart/form-data" action="{{ $document->exists ? route('staff-documents.update', $document) : route('staff-documents.store') }}" class="card card-body" id="document-form">
        @csrf
        @if ($document->exists) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="person_id">Recipient <span id="recipient-optional" @if (old('document_type', $document->document_type ?: 'contract') !== 'proposal') hidden @endif>(optional for proposals)</span></label>
                <select class="form-select" id="person_id" name="person_id" @required(old('document_type', $document->document_type ?: 'contract') !== 'proposal')>
                    <option value="">Choose an account</option>
                    @foreach ($people as $person)
                        <option value="{{ $person->id }}" @selected(old('person_id', $document->person_id) == $person->id)>{{ $person->full_name }} | {{ $person->sacRole?->name }} | {{ $person->user?->email }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="document_type">Document type</label>
                <select class="form-select" id="document_type" name="document_type" required>
                    @foreach (['contract' => 'Contract', 'employment' => 'Employment letter', 'query' => 'Query letter', 'proposal' => 'Proposal', 'other' => 'Other'] as $type => $label)
                        <option value="{{ $type }}" @selected(old('document_type', $document->document_type ?: 'contract') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label" for="title">Document title</label>
                <input class="form-control" id="title" name="title" value="{{ old('title', $document->title) }}" maxlength="255" required>
            </div>
            <div class="col-12">
                <fieldset id="proposal-source" hidden>
                    <legend class="form-label fs-6">Proposal content</legend>
                    <label class="me-3"><input type="radio" name="body_source" value="text" @checked(old('body_source', $document->pdf_path ? 'pdf' : 'text') === 'text')> Formatted text</label>
                    <label><input type="radio" name="body_source" value="pdf" @checked(old('body_source', $document->pdf_path ? 'pdf' : 'text') === 'pdf')> Upload original PDF</label>
                </fieldset>
                <div id="pdf-input" hidden>
                    <label class="form-label" for="pdf_upload">PDF file (maximum 10 MB)</label>
                    <input class="form-control" id="pdf_upload" name="pdf_upload" type="file" accept="application/pdf,.pdf" data-existing="{{ $document->pdf_path ? '1' : '0' }}" disabled>
                    @if ($document->pdf_path)
                        <div class="form-text">A PDF is already saved. Select another file only to replace it. <a href="{{ route('staff-documents.preview', $document) }}" target="_blank" rel="noopener">Preview current PDF</a></div>
                    @endif
                    <div class="form-text">The school letterhead is added to each page and the original content is scaled to fit. The text editor and signature options do not apply. Encrypted PDFs and PDFs with compressed cross-reference streams are not supported.</div>
                </div>
                <div id="text-input">
                    <label class="form-label" for="body">Document text</label>
                    <input type="hidden" name="body_format" id="body-format" value="{{ $bodyFormat }}">
                    <textarea class="form-control" id="body" name="body" rows="16" maxlength="50000" required>{{ $body }}</textarea>
                    <div id="rich-controls" hidden>
                        <div class="btn-group mb-2" role="toolbar" aria-label="Text formatting">
                            <button type="button" class="btn btn-outline-secondary" data-command="bold" aria-label="Bold"><strong>B</strong></button>
                            <button type="button" class="btn btn-outline-secondary" data-command="italic" aria-label="Italic"><em>I</em></button>
                            <button type="button" class="btn btn-outline-secondary" data-command="insertUnorderedList" aria-label="Bulleted list">Bullets</button>
                            <button type="button" class="btn btn-outline-secondary" data-command="insertOrderedList" aria-label="Numbered list">Numbered</button>
                            <button type="button" class="btn btn-outline-secondary" data-command="formatBlock" data-value="h2">Heading</button>
                            <button type="button" class="btn btn-outline-secondary" data-command="formatBlock" data-value="p">Paragraph</button>
                        </div>
                        <div id="rich-editor" class="form-control" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Document text" style="min-height: 20rem; overflow-wrap: anywhere">{!! $editorContent !!}</div>
                        <p class="form-text">Paste formatted content from Word or Google Docs. To preserve PDF content, upload the original PDF instead.</p>
                        <div id="editor-error" class="text-danger" role="alert" hidden></div>
                    </div>
                </div>
            </div>
            <div class="col-12" id="academy-signature-option" @if (old('document_type', $document->document_type ?: 'contract') !== 'proposal' || old('body_source', $document->pdf_path ? 'pdf' : 'text') === 'pdf') hidden @endif>
                <div class="form-check">
                    <input type="hidden" name="include_academy_signature" value="0">
                    <input class="form-check-input" id="include_academy_signature" name="include_academy_signature" type="checkbox" value="1" @checked(old('include_academy_signature', $document->document_type === 'proposal' && $document->include_academy_signature))>
                    <label class="form-check-label" for="include_academy_signature">Include academy signature and sign-off</label>
                </div>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input type="hidden" name="requires_staff_signature" value="0">
                    <input class="form-check-input" id="requires_staff_signature" name="requires_staff_signature" type="checkbox" value="1" @checked(old('requires_staff_signature', $document->requires_staff_signature))>
                    <label class="form-check-label" for="requires_staff_signature">Include staff signature and date lines</label>
                </div>
            </div>
            <div class="col-12">
                @include('partials.audit-fields', ['auditEntry' => $document])
            </div>
            <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                <button class="btn btn-primary" type="submit"><i class="la la-save" aria-hidden="true"></i> Save draft</button>
                <a class="btn btn-outline-secondary" href="{{ route('staff-documents.index') }}">Cancel</a>
            </div>
        </div>
    </form>
@endsection

@push('after_styles')
    <style>
        #rich-editor table { border-collapse: collapse; width: 100%; }
        #rich-editor th, #rich-editor td { border: 1px solid #bbb; padding: 4px; }
        #rich-editor li > p { margin: 0; }
    </style>
@endpush

@push('after_scripts')
    <script>
        const documentType = document.getElementById('document_type');
        const recipient = document.getElementById('person_id');
        const recipientOptional = document.getElementById('recipient-optional');
        const documentForm = document.getElementById('document-form');
        const sourceOptions = document.querySelectorAll('input[name="body_source"]');
        const sourceField = document.getElementById('proposal-source');
        const pdfInput = document.getElementById('pdf-input');
        const pdfUpload = document.getElementById('pdf_upload');
        const textInput = document.getElementById('text-input');
        const academySignatureOption = document.getElementById('academy-signature-option');
        const body = document.getElementById('body');
        const bodyFormat = document.getElementById('body-format');
        const richControls = document.getElementById('rich-controls');
        const editor = document.getElementById('rich-editor');
        const editorError = document.getElementById('editor-error');
        let richMode = false;
        let pendingPaste = false;
        let initialFormat = bodyFormat.value;
        let retainedHtml = null;
        let plainAtSwitch = null;

        function updateDocumentMode() {
            const isProposal = documentType.value === 'proposal';
            recipient.required = !isProposal;
            recipientOptional.hidden = !isProposal;
            sourceField.hidden = !isProposal;
            if (!isProposal) document.querySelector('input[name="body_source"][value="text"]').checked = true;
            const isPdf = isProposal && document.querySelector('input[name="body_source"]:checked').value === 'pdf';
            academySignatureOption.hidden = !isProposal || isPdf;
            pdfInput.hidden = !isPdf;
            pdfUpload.disabled = !isPdf;
            pdfUpload.required = isPdf && pdfUpload.dataset.existing !== '1';
            textInput.hidden = isPdf;
            if (isProposal && !richMode) {
                if (retainedHtml !== null && body.value === plainAtSwitch) {
                    editor.innerHTML = retainedHtml;
                } else if (initialFormat !== 'html') {
                    const text = document.createElement('div');
                    text.textContent = body.value;
                    editor.innerHTML = text.innerHTML.replace(/\n/g, '<br>');
                }
                richMode = true;
            } else if (!isProposal && richMode) {
                retainedHtml = editor.innerHTML;
                body.value = editor.innerText;
                plainAtSwitch = body.value;
                bodyFormat.value = 'plain';
                richMode = false;
            }
            initialFormat = 'plain';
            body.hidden = isProposal;
            richControls.hidden = !isProposal;
            body.required = !isPdf && !isProposal;
        }

        documentType.addEventListener('change', updateDocumentMode);
        sourceOptions.forEach(option => option.addEventListener('change', updateDocumentMode));
        updateDocumentMode();

        richControls.querySelectorAll('[data-command]').forEach(button => {
            button.addEventListener('mousedown', event => event.preventDefault());
            button.addEventListener('click', () => {
                editor.focus();
                document.execCommand(button.dataset.command, false, button.dataset.value || null);
            });
        });

        editor.addEventListener('drop', event => event.preventDefault());
        editor.addEventListener('paste', async event => {
            event.preventDefault();
            if (pendingPaste) return;
            const html = event.clipboardData.getData('text/html');
            if (!html) {
                document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
                return;
            }
            const selection = window.getSelection();
            const range = selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
            pendingPaste = true;
            documentType.disabled = true;
            sourceOptions.forEach(option => option.disabled = true);
            editorError.hidden = true;
            try {
                const response = await fetch(@json(route('staff-documents.sanitize')), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': documentForm.querySelector('input[name="_token"]').value},
                    body: JSON.stringify({html})
                });
                if (!response.ok) throw new Error('Unable to paste formatted text. Try again or paste plain text.');
                const result = await response.json();
                editor.focus();
                if (range && editor.contains(range.commonAncestorContainer)) {
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                document.execCommand('insertHTML', false, result.html);
            } catch (error) {
                editorError.textContent = error.message || 'Unable to paste formatted text.';
                editorError.hidden = false;
            } finally {
                pendingPaste = false;
                documentType.disabled = false;
                sourceOptions.forEach(option => option.disabled = false);
            }
        });

        documentForm.addEventListener('submit', event => {
            if (pendingPaste) {
                event.preventDefault();
                editorError.textContent = 'Wait for the formatted text to finish pasting.';
                editorError.hidden = false;
                return;
            }
            if (richMode && !textInput.hidden) {
                body.value = editor.innerHTML;
                bodyFormat.value = 'html';
                if (!editor.innerText.trim() || body.value.length > 50000) {
                    event.preventDefault();
                    editorError.textContent = !editor.innerText.trim() ? 'Document text is required.' : 'Document text is too long.';
                    editorError.hidden = false;
                    editor.focus();
                }
            }
        });
    </script>
@endpush
