<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RfidCard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccessCardController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'revoked'])],
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? 'all';

        $cards = RfidCard::query()
            ->with(['contact.person.sacRole', 'contact.childLinks.child'])
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'revoked', fn ($query) => $query->whereNotNull('revoked_at'))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($searchQuery) use ($search) {
                    $searchQuery->where('uid', 'like', "%{$search}%")
                        ->orWhereHas('contact', function ($contactQuery) use ($search) {
                            $contactQuery->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhereHas('person', function ($personQuery) use ($search) {
                                    $personQuery->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%");
                                })
                                ->orWhereHas('childLinks.child', function ($studentQuery) use ($search) {
                                    $studentQuery->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%")
                                        ->orWhere('student_id', 'like', "%{$search}%");
                                });
                        });
                    });
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('access-cards.index', compact('cards', 'search', 'status'));
    }
}
