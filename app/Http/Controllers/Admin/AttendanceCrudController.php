<?php

namespace App\Http\Controllers\Admin;

use App\Models\Attendance;
use App\Models\AbsenceNotice;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

class AttendanceCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(Attendance::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/attendance');
        CRUD::setEntityNameStrings('attendance record', 'attendance records');
        CRUD::addClause('with', [
            'child',
            'droppedOffRecordedBy',
            'pickedUpRecordedBy',
        ]);
    }

    public function index()
    {
        $this->crud->hasAccessOrFail('list');

        $date = $this->selectedDate();
        $summaryQuery = Attendance::query();
        if (is_string($date) && $date !== '') {
            $summaryQuery->whereDate('attendance_date', $date);
        } elseif ($month = $this->selectedMonth()) {
            $summaryQuery->whereYear('attendance_date', $month[0])
                ->whereMonth('attendance_date', $month[1]);
        }
        $summary = $summaryQuery
            ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN picked_up_at IS NULL THEN 1 ELSE 0 END) as present_count, SUM(CASE WHEN picked_up_at IS NOT NULL THEN 1 ELSE 0 END) as picked_up_count')
            ->first();

        $this->data['crud'] = $this->crud;
        $this->data['title'] = $this->crud->getTitle() ?? mb_ucfirst($this->crud->entity_name_plural);
        $this->data['controller'] = get_class($this);
        $this->data['selectedAttendanceDate'] = $date;
        $this->data['attendanceStats'] = [
            'total' => (int) ($summary->total_count ?? 0),
            'present' => (int) ($summary->present_count ?? 0),
            'picked_up' => (int) ($summary->picked_up_count ?? 0),
        ];

        $noticeQuery = AbsenceNotice::query()->whereNull('cancelled_at')->with(['child', 'reporter.person']);
        if (is_string($date) && $date !== '') {
            $noticeQuery->whereDate('absence_date', $date);
        } elseif ($month = $this->selectedMonth()) {
            $noticeQuery->whereYear('absence_date', $month[0])->whereMonth('absence_date', $month[1]);
        } else {
            $noticeQuery->whereDate('absence_date', '>=', now('Africa/Lagos')->toDateString());
        }
        $notices = $noticeQuery->orderBy('absence_date')->orderBy('id')->get();
        $attendanceKeys = Attendance::query()
            ->whereIn('child_id', $notices->pluck('child_id'))
            ->whereIn('attendance_date', $notices->map(fn ($notice) => $notice->absence_date->format('Y-m-d'))->unique())
            ->get(['child_id', 'attendance_date'])
            ->mapWithKeys(fn ($attendance) => [$attendance->child_id.':'.substr((string) $attendance->getRawOriginal('attendance_date'), 0, 10) => true]);
        $this->data['absenceNotices'] = $notices;
        $this->data['absenceAttendanceKeys'] = $attendanceKeys;

        return view('vendor.backpack.crud.attendance_list', $this->data);
    }

    protected function setupListOperation(): void
    {
        $date = $this->selectedDate();
        if (is_string($date) && $date !== '') {
            CRUD::addClause('whereDate', 'attendance_date', $date);
        } elseif ($month = $this->selectedMonth()) {
            CRUD::addClause('whereYear', 'attendance_date', $month[0]);
            CRUD::addClause('whereMonth', 'attendance_date', $month[1]);
        }

        $status = request()->query('status');
        if ($status === 'present' || request()->boolean('present')) {
            CRUD::addClause('whereNull', 'picked_up_at');
        } elseif ($status === 'picked_up') {
            CRUD::addClause('whereNotNull', 'picked_up_at');
        }

        CRUD::orderBy('attendance_date', 'desc');
        CRUD::orderBy('dropped_off_at', 'desc');

        CRUD::column('attendance_date')->type('date')->label('Date');
        CRUD::column('child.student_id')->label('Student ID');
        CRUD::column('child.full_name')->label('Child');
        CRUD::addColumn([
            'name' => 'dropped_off_at',
            'label' => 'Dropped off',
            'type' => 'closure',
            'function' => fn (Attendance $entry) => $entry->dropped_off_at?->copy()->setTimezone('Africa/Lagos')->format('Y-m-d g:i:s A'),
        ]);
        CRUD::column('dropped_off_by_name')->label('Dropped off by');
        CRUD::addColumn([
            'name' => 'picked_up_at',
            'label' => 'Picked up',
            'type' => 'closure',
            'function' => fn (Attendance $entry) => $entry->picked_up_at?->copy()->setTimezone('Africa/Lagos')->format('Y-m-d g:i:s A'),
        ]);
        CRUD::column('picked_up_by_name')->label('Picked up by');
        CRUD::addColumn([
            'name' => 'status',
            'label' => 'Status',
            'type' => 'text',
        ]);

        CRUD::setOperationSetting('exportButtons', true);
        CRUD::setOperationSetting('showExportButton', true);
        CRUD::setPersistentTable(false);

        $this->crud->removeButton('preview');
        $this->crud->removeButton('show');
        $this->crud->removeButton('create');
        $this->crud->removeButton('update');
        $this->crud->removeButton('delete');
    }

    private function selectedDate(): ?string
    {
        $date = request()->query('date');
        if (is_string($date) && $date !== '') {
            return $date;
        }

        return $this->selectedMonth() ? null : now('Africa/Lagos')->toDateString();
    }

    private function selectedMonth(): ?array
    {
        $month = request()->query('month');
        if (!is_string($month) || !preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $matches)) {
            return null;
        }

        $year = (int) $matches[1];
        if ($year < 1) {
            return null;
        }

        return [$year, (int) $matches[2]];
    }

    protected function setupShowOperation(): void
    {
        CRUD::column('attendance_date')->type('date')->label('Date');
        CRUD::column('child.student_id')->label('Student ID');
        CRUD::column('child.full_name')->label('Child');
        CRUD::addColumn([
            'name' => 'dropped_off_at',
            'label' => 'Dropped off',
            'type' => 'closure',
            'function' => fn (Attendance $entry) => $entry->dropped_off_at?->copy()->setTimezone('Africa/Lagos')->format('Y-m-d g:i:s A'),
        ]);
        CRUD::column('dropped_off_by_name')->label('Dropped off by');
        CRUD::column('droppedOffRecordedBy.name')->label('Drop-off recorded by');
        CRUD::column('dropped_off_method')->label('Drop-off method');
        CRUD::addColumn([
            'name' => 'picked_up_at',
            'label' => 'Picked up',
            'type' => 'closure',
            'function' => fn (Attendance $entry) => $entry->picked_up_at?->copy()->setTimezone('Africa/Lagos')->format('Y-m-d g:i:s A'),
        ]);
        CRUD::column('picked_up_by_name')->label('Picked up by');
        CRUD::column('pickedUpRecordedBy.name')->label('Pickup recorded by');
        CRUD::column('picked_up_method')->label('Pickup method');
        CRUD::column('status')->label('Status');

        $this->crud->removeButton('update');
        $this->crud->removeButton('delete');
    }
}
