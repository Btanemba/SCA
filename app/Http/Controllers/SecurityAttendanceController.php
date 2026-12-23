<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\ChildPickupContact;
use App\Models\Person;
use App\Models\RfidCard;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SecurityAttendanceController extends Controller
{
    private const PICKUP_COOLDOWN_MINUTES = 5;
    private const ATTENDANCE_TIMEZONE = 'Africa/Lagos';

    public function index()
    {
        $this->ensureSecurityUser();

        return view('security.attendance');
    }

    public function kiosk()
    {
        $this->ensureSecurityUser();

        return view('security.kiosk');
    }

    public function scan(Request $request): JsonResponse
    {
        $this->ensureSecurityUser();
        $data = $request->validate([
            'uid' => ['required', 'string', 'max:64'],
            'child_ids' => ['sometimes', 'array'],
            'child_ids.*' => ['integer'],
        ]);
        $uid = RfidCard::normalize($data['uid']);

        $card = $uid ? RfidCard::query()->active()->where('uid', $uid)->with('contact')->first() : null;
        if (! $card?->contact) {
            return response()->json(['message' => 'Unknown or deactivated card. Please see the front desk.'], 404);
        }

        $contact = $card->contact;
        $scanAt = now();
        $isConfirmation = array_key_exists('child_ids', $data);
        $selectedIds = $isConfirmation ? collect($data['child_ids'])->map(fn ($id) => (int) $id)->unique() : collect();

        $children = DB::transaction(function () use ($contact, $scanAt, $isConfirmation, $selectedIds) {
            $today = $scanAt->copy()->setTimezone(self::ATTENDANCE_TIMEZONE)->toDateString();
            $userId = backpack_user()->getKey();

            $links = ChildPickupContact::query()
                ->where('pickup_contact_id', $contact->getKey())
                ->whereHas('child.sacRole', fn ($query) => $query->where('code', Person::ROLE_STUDENT))
                ->with('child')
                ->orderBy('child_id')
                ->get()
                ->unique('child_id');

            $hasPresentChild = Attendance::query()
                ->whereIn('child_id', $links->pluck('child_id'))
                ->whereDate('attendance_date', $today)
                ->whereNotNull('dropped_off_at')
                ->whereNull('picked_up_at')
                ->exists();

            return $links
                ->map(function (ChildPickupContact $link) use ($contact, $userId, $today, $scanAt, $isConfirmation, $selectedIds, $hasPresentChild) {
                    $child = $link->child;
                    $attendance = Attendance::query()
                        ->where('child_id', $child->getKey())
                        ->whereDate('attendance_date', $today)
                        ->lockForUpdate()
                        ->first();

                    if (! $attendance) {
                        if ($hasPresentChild) {
                            return $this->scanResult($child, 'not_dropped_off', 'Not dropped off today', null, $link->relationship);
                        }

                        if (! $link->can_drop_off) {
                            return $this->scanResult($child, 'not_authorized', 'Not authorized to drop off', null, $link->relationship);
                        }

                        if (! $isConfirmation) {
                            return $this->scanResult($child, 'ready_drop_off', 'Ready for drop-off', null, $link->relationship, true);
                        }

                        if (! $selectedIds->contains($child->getKey())) {
                            return $this->scanResult($child, 'not_selected', 'Not selected', null, $link->relationship);
                        }

                        $attendance = Attendance::create([
                            'child_id' => $child->getKey(),
                            'attendance_date' => $today,
                            'dropped_off_at' => $scanAt,
                            'dropped_off_by_contact_id' => $contact->getKey(),
                            'dropped_off_by_name' => $contact->full_name,
                            'dropped_off_recorded_by' => $userId,
                            'dropped_off_method' => 'rfid',
                        ]);

                        return $this->scanResult($child, 'dropped_off', 'Dropped off', $attendance->dropped_off_at, $link->relationship);
                    }

                    if ($attendance->is_present) {
                        if ($attendance->dropped_off_at->gt($scanAt->copy()->subMinutes(self::PICKUP_COOLDOWN_MINUTES))) {
                            return $this->scanResult($child, 'already_present', 'Already checked in', $attendance->dropped_off_at, $link->relationship);
                        }

                        if (! $link->can_pick_up) {
                            return $this->scanResult($child, 'not_authorized', 'Not authorized to pick up', null, $link->relationship);
                        }

                        if (! $isConfirmation) {
                            return $this->scanResult($child, 'ready_pick_up', 'Ready for pickup', null, $link->relationship, true);
                        }

                        if (! $selectedIds->contains($child->getKey())) {
                            return $this->scanResult($child, 'not_selected', 'Not selected', null, $link->relationship);
                        }

                        $attendance->update([
                            'picked_up_at' => $scanAt,
                            'picked_up_by_contact_id' => $contact->getKey(),
                            'picked_up_by_name' => $contact->full_name,
                            'picked_up_recorded_by' => $userId,
                            'picked_up_method' => 'rfid',
                        ]);

                        return $this->scanResult($child, 'picked_up', 'Picked up', $attendance->picked_up_at, $link->relationship);
                    }

                    return $this->scanResult($child, 'completed', 'Already picked up today', $attendance->picked_up_at, $link->relationship);
                })
                ->values();
        });

        return response()->json([
            'preview' => ! $isConfirmation,
            'contact' => [
                'name' => $contact->full_name,
                'image_url' => $contact->image_path ? Storage::disk('public')->url($contact->image_path) : null,
            ],
            'children' => $children,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $this->ensureSecurityUser();

        $term = trim((string) $request->query('term', ''));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $today = now(self::ATTENDANCE_TIMEZONE)->toDateString();
        $children = Person::query()
            ->whereHas('sacRole', fn ($query) => $query->where('code', Person::ROLE_STUDENT))
            ->where(function ($query) use ($term) {
                $query->where('student_id', 'like', "%{$term}%")
                    ->orWhere('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%");
            })
            ->with([
                'pickupContactLinks.contact',
                'attendances' => fn ($query) => $query->whereDate('attendance_date', $today),
            ])
            ->orderBy('student_id')
            ->limit(15)
            ->get();

        return response()->json($children->map(function (Person $child) {
            $attendance = $child->attendances->first();

            return [
                'id' => $child->getKey(),
                'student_id' => $child->student_id,
                'name' => $child->full_name,
                'age' => $child->date_of_birth?->age,
                'image_url' => $child->image_path ? Storage::disk('public')->url($child->image_path) : null,
                'attendance' => $attendance ? [
                    'id' => $attendance->getKey(),
                    'dropped_off_at' => $attendance->dropped_off_at?->copy()->setTimezone(self::ATTENDANCE_TIMEZONE)->format('F j, Y g:i:s A'),
                    'dropped_off_by_name' => $attendance->dropped_off_by_name,
                    'picked_up_at' => $attendance->picked_up_at?->copy()->setTimezone(self::ATTENDANCE_TIMEZONE)->format('F j, Y g:i:s A'),
                    'picked_up_by_name' => $attendance->picked_up_by_name,
                    'is_present' => $attendance->is_present,
                ] : null,
                'contacts' => $child->pickupContactLinks
                    ->filter(fn ($link) => $link->contact)
                    ->map(fn ($link) => [
                        'id' => $link->contact->getKey(),
                        'name' => $link->contact->full_name,
                        'image_url' => $link->contact->image_path ? Storage::disk('public')->url($link->contact->image_path) : null,
                        'relationship' => $link->relationship,
                        'can_drop_off' => $link->can_drop_off,
                        'can_pick_up' => $link->can_pick_up,
                    ])
                    ->values(),
            ];
        }));
    }

    public function dropOff(Request $request): JsonResponse
    {
        $this->ensureSecurityUser();
        $data = $request->validate([
            'child_id' => ['required', 'integer'],
            'pickup_contact_id' => ['required', 'integer'],
        ]);

        $attendance = DB::transaction(function () use ($data) {
            $child = $this->student($data['child_id']);
            $link = $child->pickupContactLinks()
                ->with('contact')
                ->where('pickup_contact_id', $data['pickup_contact_id'])
                ->where('can_drop_off', true)
                ->first();

            if (! $link?->contact) {
                $this->invalidSelection('pickup_contact_id', 'This person is not authorized to drop off this child.');
            }

            $today = now(self::ATTENDANCE_TIMEZONE)->toDateString();
            $existing = Attendance::query()
                ->where('child_id', $child->getKey())
                ->whereDate('attendance_date', $today)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $this->invalidSelection('child_id', 'This child already has an attendance record for today.');
            }

            return Attendance::create([
                'child_id' => $child->getKey(),
                'attendance_date' => $today,
                'dropped_off_at' => now(),
                'dropped_off_by_contact_id' => $link->contact->getKey(),
                'dropped_off_by_name' => $link->contact->full_name,
                'dropped_off_recorded_by' => backpack_user()->getKey(),
                'dropped_off_method' => 'manual',
            ]);
        });

        return response()->json([
            'message' => "{$attendance->child->full_name} was marked present.",
        ], 201);
    }

    public function pickUp(Request $request): JsonResponse
    {
        $this->ensureSecurityUser();
        $data = $request->validate([
            'child_id' => ['required', 'integer'],
            'pickup_contact_id' => ['required', 'integer'],
        ]);

        $attendance = DB::transaction(function () use ($data) {
            $child = $this->student($data['child_id']);
            $link = $child->pickupContactLinks()
                ->with('contact')
                ->where('pickup_contact_id', $data['pickup_contact_id'])
                ->where('can_pick_up', true)
                ->first();

            if (! $link?->contact) {
                $this->invalidSelection('pickup_contact_id', 'This person is not authorized to pick up this child.');
            }

            $attendance = Attendance::query()
                ->where('child_id', $child->getKey())
                ->whereDate('attendance_date', now(self::ATTENDANCE_TIMEZONE)->toDateString())
                ->lockForUpdate()
                ->first();

            if (! $attendance) {
                $this->invalidSelection('child_id', 'This child has not been dropped off today.');
            }

            if ($attendance->picked_up_at) {
                $this->invalidSelection('child_id', 'This child has already been picked up today.');
            }

            $attendance->update([
                'picked_up_at' => now(),
                'picked_up_by_contact_id' => $link->contact->getKey(),
                'picked_up_by_name' => $link->contact->full_name,
                'picked_up_recorded_by' => backpack_user()->getKey(),
                'picked_up_method' => 'manual',
            ]);

            return $attendance;
        });

        return response()->json([
            'message' => "{$attendance->child->full_name} was marked picked up.",
        ]);
    }

    protected function student(int $id): Person
    {
        return Person::query()
            ->whereKey($id)
            ->whereHas('sacRole', fn ($query) => $query->where('code', Person::ROLE_STUDENT))
            ->firstOrFail();
    }

    protected function scanResult(Person $child, string $action, string $label, ?CarbonInterface $time = null, ?string $relationship = null, bool $selectable = false): array
    {
        return [
            'id' => $child->getKey(),
            'name' => $child->full_name,
            'student_id' => $child->student_id,
            'relationship' => $relationship,
            'image_url' => $child->image_path ? Storage::disk('public')->url($child->image_path) : null,
            'action' => $action,
            'label' => $label,
            'time' => $time?->copy()->setTimezone(self::ATTENDANCE_TIMEZONE)->format('g:i:s A'),
            'selectable' => $selectable,
        ];
    }

    protected function ensureSecurityUser(): void
    {
        abort_unless(
            backpack_user()?->person?->sacRole?->code === Person::ROLE_SECURITY,
            403
        );
    }

    protected function invalidSelection(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
