<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateInvitationWhatsAppTemplateRequest;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;

class InvitationWhatsAppTemplateController extends Controller
{
    public function __invoke(UpdateInvitationWhatsAppTemplateRequest $request): RedirectResponse
    {
        $invitation = $request->attributes->get('customerInvitation');
        abort_unless($invitation instanceof Invitation, 403);

        $invitation->update([
            'whatsapp_message_template' => $request->validated('whatsapp_greeting')
                ."\n{nama_tamu}\n\n"
                .$request->validated('whatsapp_description')
                ."\n\n"
                .Invitation::WHATSAPP_LINK_LABEL
                ."\n{link_undangan}",
        ]);

        return redirect()->route('customer.dashboard')->with('success', 'Template pesan WhatsApp berhasil disimpan.');
    }
}
