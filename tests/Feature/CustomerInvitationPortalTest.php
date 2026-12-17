<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\InvitationGuest;
use App\Models\Order;
use App\Models\ServicePackage;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerInvitationPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_login_with_unique_invitation_code_and_logout(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');

        $this->get(route('customer.dashboard'))->assertRedirect(route('customer.login'));
        $this->post(route('customer.login.store'), ['access_code' => 'wrong-code'])->assertSessionHasErrors('access_code');
        $this->post(route('customer.login.store'), ['access_code' => strtolower($invitation->customer_access_code)])
            ->assertRedirect(route('customer.dashboard'))
            ->assertSessionHas('customer_invitation_id', $invitation->id);

        $this->get(route('customer.dashboard'))->assertOk()->assertSee('Rigan Salsa');
        $this->post(route('customer.logout'))->assertRedirect(route('customer.login'));
        $this->get(route('customer.dashboard'))->assertRedirect(route('customer.login'));
    }

    public function test_customer_pages_render_the_access_code_field_and_logout_confirmation(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');

        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('for="access_code"', false)
            ->assertSee('placeholder="MEMOIRE-XXXXXXXX"', false);

        $this->withSession(['customer_invitation_id' => $invitation->id])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('sweetalert2@11', false)
            ->assertSee('js-logout-form', false)
            ->assertSee('Keluar dari portal?');
    }

    public function test_paid_eligible_order_code_can_login_to_customer_order_dashboard(): void
    {
        $package = ServicePackage::create(['name' => 'Timeless', 'price' => 249000, 'is_active' => true]);
        $order = Order::factory()->create([
            'service_package_id' => $package->id,
            'package' => 'Timeless',
            'customer_name' => 'Nadia Memoire',
            'payment_status' => 'paid',
            'customer_access_code' => 'MEMOIRE-PAID1234',
        ]);

        $this->post(route('customer.login.store'), ['access_code' => 'memoire-paid1234'])
            ->assertRedirect(route('customer.dashboard'))
            ->assertSessionHas('customer_order_id', $order->id);

        $this->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Nadia Memoire')
            ->assertSee('Timeless')
            ->assertSee('MEMOIRE-PAID1234');
    }

    public function test_unpaid_or_simple_order_code_cannot_login_to_customer_dashboard(): void
    {
        $simple = ServicePackage::create(['name' => 'Simple', 'price' => 99000, 'is_active' => true]);
        Order::factory()->create([
            'service_package_id' => $simple->id,
            'package' => 'Simple',
            'payment_status' => 'paid',
            'customer_access_code' => 'MEMOIRE-SIMPLE01',
        ]);
        $timeless = ServicePackage::create(['name' => 'Timeless', 'price' => 249000, 'is_active' => true]);
        Order::factory()->create([
            'service_package_id' => $timeless->id,
            'package' => 'Timeless',
            'payment_status' => 'unpaid',
            'customer_access_code' => 'MEMOIRE-UNPAID01',
        ]);

        $this->post(route('customer.login.store'), ['access_code' => 'MEMOIRE-SIMPLE01'])
            ->assertSessionHasErrors('access_code');
        $this->post(route('customer.login.store'), ['access_code' => 'MEMOIRE-UNPAID01'])
            ->assertSessionHasErrors('access_code');
    }

    public function test_dashboard_statistics_and_guest_list_only_contain_logged_in_customer_data(): void
    {
        $first = $this->createInvitation('rigan-salsa', 'FIRSTCODE123');
        $second = $this->createInvitation('dimas-putri', 'SECONDCODE12');
        $first->guests()->createMany([
            ['name' => 'Budi', 'slug' => 'budi', 'phone' => '0811', 'opened_at' => now(), 'open_count' => 2, 'rsvp_status' => InvitationGuest::RSVP_ATTENDING],
            ['name' => 'Rina', 'slug' => 'rina', 'phone' => '0822', 'rsvp_status' => InvitationGuest::RSVP_DECLINED],
            ['name' => 'Andi', 'slug' => 'andi', 'phone' => '0833', 'rsvp_status' => InvitationGuest::RSVP_PENDING],
        ]);
        $second->guests()->create(['name' => 'Rahasia Customer Lain', 'slug' => 'rahasia', 'phone' => '0899']);

        $this->withSession(['customer_invitation_id' => $first->id])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['3', 'Undangan dikirim'])
            ->assertSeeInOrder(['1', 'Undangan dibuka'])
            ->assertSee('Budi')
            ->assertSee('Rina')
            ->assertSee('Andi')
            ->assertDontSee('Rahasia Customer Lain');
    }

    public function test_customer_dashboard_prepares_individual_whatsapp_messages(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        $guest = $invitation->guests()->create([
            'name' => 'Budi & Partner',
            'slug' => 'budi-partner',
            'phone' => '0812-3456-7890',
        ]);
        $invitation->guests()->create([
            'name' => 'Rina Tanpa Nomor',
            'slug' => 'rina-tanpa-nomor',
            'phone' => null,
        ]);
        $guestUrl = route('public.invitations.show', [
            'invitationSlug' => $invitation->slug,
            'guestSlug' => $guest->slug,
        ]);
        $message = $invitation->whatsappMessageFor($guest->name, $guestUrl);

        $this->withSession(['customer_invitation_id' => $invitation->id])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Buka chat tamu satu per satu.')
            ->assertDontSee('id="select-all-guests"', false)
            ->assertDontSee('id="send-bulk-whatsapp"', false)
            ->assertSee('https://web.whatsapp.com/send?phone=6281234567890&amp;text='.rawurlencode($message), false)
            ->assertSee('whatsapp://send?phone=6281234567890&amp;text='.rawurlencode($message), false)
            ->assertDontSee('Kirim undangan ke WhatsApp Rina Tanpa Nomor');
    }

    public function test_customer_marks_a_guest_sent_only_after_explicit_action(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        $guest = $invitation->guests()->create(['name' => 'Budi', 'slug' => 'budi', 'phone' => '081234567890']);
        $session = ['customer_invitation_id' => $invitation->id];

        $this->withSession($session)->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('data-mark-whatsapp-url="'.route('customer.guests.whatsapp-sent', $guest).'"', false);
        $this->assertNull($guest->fresh()->whatsapp_sent_at);

        $this->withSession($session)->post(route('customer.guests.whatsapp-sent', $guest))
            ->assertRedirect(route('customer.dashboard'));
        $this->assertNotNull($guest->fresh()->whatsapp_sent_at);
        $this->withSession($session)->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Undangan ditandai terkirim')
            ->assertDontSee('data-mark-whatsapp-url="'.route('customer.guests.whatsapp-sent', $guest).'"', false);
    }

    public function test_customer_can_customize_whatsapp_message_template(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        $guest = $invitation->guests()->create([
            'name' => 'Rigan',
            'slug' => 'rigan',
            'phone' => '081234567890',
        ]);
        $session = ['customer_invitation_id' => $invitation->id];
        $greeting = 'Halo';
        $description = 'Kami berharap kamu dapat hadir di hari bahagia kami.';
        $template = "{$greeting}\n{nama_tamu}\n\n{$description}\n\nSilakan membuka undangan melalui:\n{link_undangan}";

        $this->withSession($session)
            ->patch(route('customer.whatsapp-template.update'), [
                'whatsapp_greeting' => $greeting,
                'whatsapp_description' => $description,
            ])
            ->assertRedirect(route('customer.dashboard'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('invitations', [
            'id' => $invitation->id,
            'whatsapp_message_template' => $template,
        ]);

        $guestUrl = route('public.invitations.show', [
            'invitationSlug' => $invitation->slug,
            'guestSlug' => $guest->slug,
        ]);

        $this->withSession($session)
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Atur pesan WhatsApp')
            ->assertSee(rawurlencode("Halo\nRigan\n\n{$description}\n\nSilakan membuka undangan melalui:\n{$guestUrl}"), false)
            ->assertDontSee('{nama_tamu}')
            ->assertDontSee('{link_undangan}');

        $this->withSession($session)
            ->patch(route('customer.whatsapp-template.update'), [
                'whatsapp_greeting' => 'Kepada Yth.',
                'whatsapp_description' => '',
            ])
            ->assertSessionHasErrors('whatsapp_description');
    }

    public function test_customer_can_create_update_and_delete_only_their_own_guests(): void
    {
        $first = $this->createInvitation('rigan-salsa', 'FIRSTCODE123');
        $second = $this->createInvitation('dimas-putri', 'SECONDCODE12');
        $otherGuest = $second->guests()->create(['name' => 'Tamu Customer Lain', 'slug' => 'tamu-lain', 'phone' => '0812']);
        $session = ['customer_invitation_id' => $first->id];

        $this->withSession($session)->post(route('customer.guests.store'), [
            'guests' => [
                ['name' => 'Budi & Partner', 'phone' => '08123456789'],
                ['name' => 'Rina', 'phone' => ''],
            ],
        ])->assertRedirect(route('customer.dashboard'));

        $guest = $first->guests()->where('name', 'Budi & Partner')->firstOrFail();
        $this->assertSame('budi-partner', $guest->slug);
        $this->assertNotNull($guest->token);
        $this->assertSame(InvitationGuest::RSVP_PENDING, $guest->rsvp_status);
        $this->assertDatabaseHas('invitation_guests', [
            'invitation_id' => $first->id,
            'name' => 'Rina',
            'phone' => null,
            'slug' => 'rina',
        ]);

        $this->withSession($session)->put(route('customer.guests.update', $guest), [
            'name' => 'Budi & Keluarga',
            'phone' => '08123456789',
            'rsvp_status' => InvitationGuest::RSVP_PENDING,
        ])->assertRedirect(route('customer.dashboard'));
        $this->assertDatabaseHas('invitation_guests', ['id' => $guest->id, 'slug' => 'budi-keluarga', 'rsvp_status' => 'pending']);

        $this->withSession($session)->get(route('customer.guests.edit', $otherGuest))->assertNotFound();
        $this->withSession($session)->delete(route('customer.guests.destroy', $otherGuest))->assertNotFound();
        $this->assertModelExists($otherGuest);

        $this->withSession($session)->delete(route('customer.guests.destroy', $guest))->assertRedirect(route('customer.dashboard'));
        $this->assertModelMissing($guest);
    }

    public function test_customer_can_prepare_multiple_guests_before_saving(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        $session = ['customer_invitation_id' => $invitation->id];

        $this->withSession($session)
            ->get(route('customer.guests.create'))
            ->assertOk()
            ->assertSee('Tamu siap disimpan')
            ->assertSee('Simpan semua tamu')
            ->assertSee('data-add-draft', false)
            ->assertSee('draftStorageKey', false)
            ->assertSee('localStorage.setItem', false);

        $this->withSession($session)
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Draft daftar tamu ditemukan')
            ->assertSee('Lanjutkan draft')
            ->assertSee('data-guest-draft-notice', false);

        $this->withSession($session)->post(route('customer.guests.store'), [
            'guests' => [
                ['name' => 'Nama Sama', 'phone' => '0811'],
                ['name' => 'nama sama', 'phone' => '0822'],
            ],
        ])->assertSessionHasErrors('guests.1.name');

        $this->assertDatabaseCount('invitation_guests', 0);
    }

    public function test_customer_can_store_more_than_one_hundred_guests_as_json(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        $guests = collect(range(1, 200))
            ->map(fn (int $number): array => [
                'name' => 'Tamu '.$number,
                'phone' => '0812'.str_pad((string) $number, 8, '0', STR_PAD_LEFT),
            ])
            ->all();

        $this->withSession(['customer_invitation_id' => $invitation->id])
            ->postJson(route('customer.guests.store'), ['guests' => $guests])
            ->assertOk()
            ->assertJsonPath('redirect', route('customer.dashboard'));

        $this->assertDatabaseCount('invitation_guests', 200);
    }

    public function test_json_validation_error_does_not_store_a_partial_guest_list(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');

        $this->withSession(['customer_invitation_id' => $invitation->id])
            ->postJson(route('customer.guests.store'), [
                'guests' => [
                    ['name' => 'Nama Sama', 'phone' => '0811'],
                    ['name' => 'nama sama', 'phone' => 'nomor tidak valid'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guests.1.name', 'guests.1.phone']);

        $this->assertDatabaseCount('invitation_guests', 0);
    }

    public function test_personal_guest_can_submit_rsvp_and_wish_visible_on_customer_dashboard(): void
    {
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        $guest = $invitation->guests()->create([
            'name' => 'Budi & Partner',
            'slug' => 'budi-partner',
            'phone' => '0812',
        ]);

        $this->postJson(route('public.invitations.respond', [
            'invitationSlug' => $invitation->slug,
            'guestSlug' => $guest->slug,
        ]), [
            'attendance' => 'attending',
            'guest_count' => 2,
            'message' => 'Semoga selalu bahagia dan penuh berkah.',
        ])->assertOk()
            ->assertJsonPath('rsvp.guest_name', 'Budi & Partner')
            ->assertJsonPath('rsvp.attendance', 'attending')
            ->assertJsonPath('rsvp.guest_count', 2);

        $this->assertDatabaseHas('invitation_guests', [
            'id' => $guest->id,
            'rsvp_status' => InvitationGuest::RSVP_ATTENDING,
            'party_size' => 2,
            'wish_message' => 'Semoga selalu bahagia dan penuh berkah.',
        ]);

        $this->withSession(['customer_invitation_id' => $invitation->id])
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Tamu yang akan hadir')
            ->assertSee('Semua ucapan tamu')
            ->assertSee('Budi &amp; Partner', false)
            ->assertSee('Semoga selalu bahagia dan penuh berkah.');
    }

    public function test_invitation_response_adapter_recognizes_anggun_andi_forms(): void
    {
        $this->get(route('public.invitations.rsvp-adapter'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
            ->assertSee("form.closest('.reply-card')", false)
            ->assertSee("form.closest('.love-wishes')", false)
            ->assertSee('Konfirmasi kehadiran berhasil dikirim kepada pengantin.', false)
            ->assertSee('ucapanmu berhasil dikirim kepada pengantin.', false);
    }

    public function test_personal_invitation_visit_is_counted_as_opened(): void
    {
        Storage::fake('public');
        $invitation = $this->createInvitation('rigan-salsa', 'RIGAN2026CODE');
        Storage::disk('public')->put('invitations/'.$invitation->template->folder_name.'/index.html', '<html><body>{{guest_name}}</body></html>');
        $guest = $invitation->guests()->create(['name' => 'Budi', 'slug' => 'budi', 'phone' => '0812']);

        $parameters = ['invitationSlug' => $invitation->slug, 'guestSlug' => $guest->slug];
        $this->get(route('public.invitations.show', $parameters))->assertOk();
        $this->get(route('public.invitations.show', $parameters))->assertOk();

        $guest->refresh();
        $this->assertNotNull($guest->opened_at);
        $this->assertSame(2, $guest->open_count);
    }

    public function test_admin_can_regenerate_customer_access_code(): void
    {
        $admin = User::factory()->create();
        $invitation = $this->createInvitation('rigan-salsa', 'OLDCODE12345');

        $this->actingAs($admin)
            ->post(route('admin.invitations.regenerate-customer-code', $invitation))
            ->assertRedirect(route('admin.invitations.show', $invitation));

        $this->assertNotSame('OLDCODE12345', $invitation->refresh()->customer_access_code);
        $this->assertStringStartsWith('MEMOIRE-', $invitation->customer_access_code);
        $this->assertSame(16, strlen($invitation->customer_access_code));
    }

    private function createInvitation(string $slug, string $accessCode): Invitation
    {
        $template = Template::create([
            'name' => 'Customer Template '.$slug,
            'slug' => 'customer-template-'.$slug,
            'folder_name' => 'customer-template-'.$slug,
            'status' => 'published',
        ]);

        return Invitation::create([
            'template_id' => $template->id,
            'name' => str($slug)->replace('-', ' ')->title()->toString(),
            'slug' => $slug,
            'groom_name' => 'Pria',
            'bride_name' => 'Wanita',
            'status' => 'published',
            'customer_access_code' => $accessCode,
        ]);
    }
}
