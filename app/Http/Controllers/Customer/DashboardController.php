<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\InvitationGuest;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var Order|null $order */
        $order = $request->attributes->get('customerOrder');
        if ($order !== null) {
            return view('customer.orders.dashboard', [
                'order' => $order->load('catalog', 'servicePackage', 'payments.invoice'),
            ]);
        }

        /** @var Invitation $invitation */
        $invitation = $request->attributes->get('customerInvitation');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,attending,declined'],
        ]);
        $guestQuery = $invitation->guests();
        $statistics = [
            'sent' => (clone $guestQuery)->whereNotNull('whatsapp_sent_at')->count(),
            'opened' => (clone $guestQuery)->whereNotNull('opened_at')->count(),
            'attending' => (clone $guestQuery)->where('rsvp_status', InvitationGuest::RSVP_ATTENDING)->count(),
            'declined' => (clone $guestQuery)->where('rsvp_status', InvitationGuest::RSVP_DECLINED)->count(),
            'pending' => (clone $guestQuery)->where('rsvp_status', InvitationGuest::RSVP_PENDING)->count(),
            'wishes' => (clone $guestQuery)->whereNotNull('wish_message')->count(),
        ];
        $filteredGuests = $guestQuery
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $query->where(function (Builder $query) use ($term): void {
                $query->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%");
            }))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('rsvp_status', $status));
        $guests = (clone $filteredGuests)->whereNull('whatsapp_sent_at')->latest()->paginate(20, ['*'], 'guests_page')->withQueryString();
        $sentGuests = (clone $filteredGuests)->whereNotNull('whatsapp_sent_at')->latest('whatsapp_sent_at')->paginate(20, ['*'], 'sent_guests_page')->withQueryString();
        $attendees = $invitation->guests()
            ->where('rsvp_status', InvitationGuest::RSVP_ATTENDING)
            ->latest('rsvp_responded_at')
            ->paginate(10, ['*'], 'attendees_page')
            ->withQueryString();
        $wishes = $invitation->guests()
            ->whereNotNull('wish_message')
            ->latest('wish_submitted_at')
            ->paginate(10, ['*'], 'wishes_page')
            ->withQueryString();

        return view('customer.dashboard', compact('invitation', 'statistics', 'guests', 'sentGuests', 'attendees', 'wishes'));
    }
}
