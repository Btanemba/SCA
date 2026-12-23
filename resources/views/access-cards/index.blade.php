@extends('payroll.layout')

@section('payroll_content')
    <div class="mb-4">
        <h2 class="mb-1">Access Cards</h2>
        <p class="text-muted mb-0">RFID cards and their assigned contacts and students.</p>
    </div>

    <form class="row g-2 align-items-end mb-3" method="get" action="{{ route('access-cards.index') }}">
        <div class="col-md-7">
            <label class="form-label" for="access-card-search">Search</label>
            <input id="access-card-search" class="form-control" type="search" name="search" value="{{ $search }}" placeholder="Card number, contact, parent, or student">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="access-card-status">Status</label>
            <select id="access-card-status" class="form-select" name="status">
                <option value="all" @selected($status === 'all')>All cards</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="revoked" @selected($status === 'revoked')>Deactivated</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-primary" type="submit"><i class="la la-search" aria-hidden="true"></i> Search</button>
            @if ($search !== '' || $status !== 'all')
                <a class="btn btn-outline-secondary" href="{{ route('access-cards.index') }}" aria-label="Clear filters" title="Clear filters"><i class="la la-times" aria-hidden="true"></i></a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-striped table-hover table-bordered table-vcenter align-middle">
            <thead class="table-light">
                <tr>
                    <th class="text-nowrap">RFID card number</th>
                    <th class="text-nowrap">Status</th>
                    <th class="text-nowrap">Assigned contact</th>
                    <th class="text-nowrap">Parent / guardian</th>
                    <th class="text-nowrap">Linked student(s)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cards as $card)
                    @php
                        $contact = $card->contact;
                        $parent = $contact?->person;
                        $students = $contact?->childLinks
                            ->pluck('child')
                            ->filter()
                            ->unique('id')
                            ->sortBy('full_name');
                        $editStudent = $students?->first();
                    @endphp
                    <tr>
                        <td class="text-nowrap">
                            @if ($editStudent)
                                <a class="d-inline-flex align-items-center gap-2 text-primary text-decoration-underline" href="{{ backpack_url('person/'.$editStudent->getKey().'/edit') }}" target="_blank" rel="noopener noreferrer" title="Edit pickup contact for {{ $editStudent->full_name }}">
                                    <i class="la la-id-card" aria-hidden="true"></i>
                                    <strong class="font-monospace fs-4">{{ $card->uid }}</strong>
                                </a>
                            @else
                                <span class="d-inline-flex align-items-center gap-2">
                                    <i class="la la-id-card text-primary" aria-hidden="true"></i>
                                    <strong class="font-monospace fs-4">{{ $card->uid }}</strong>
                                </span>
                            @endif
                        </td>
                        <td>
                            @if ($card->revoked_at)
                                <span class="badge text-bg-secondary">Deactivated</span>
                            @else
                                <span class="badge text-bg-success">Active</span>
                            @endif
                        </td>
                        <td class="fw-semibold">{{ $contact?->full_name ?? 'No contact assigned' }}</td>
                        <td>
                            @if ($parent?->sacRole?->code === \App\Models\Person::ROLE_PARENT)
                                <span class="fw-semibold">{{ $parent->full_name }}</span>
                            @else
                                <span class="text-muted">No linked parent account</span>
                            @endif
                        </td>
                        <td>
                            @forelse ($students ?? [] as $student)
                                <div class="mb-1">
                                    <span class="fw-semibold d-block">{{ $student->full_name }}</span>
                                    @if ($student->student_id)
                                        <small class="text-muted">{{ $student->student_id }}</small>
                                    @endif
                                </div>
                            @empty
                                <span class="text-muted">No linked students</span>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No access cards found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $cards->links() }}
@endsection
