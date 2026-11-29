<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Invitation extends Model
{
    public const DEFAULT_WHATSAPP_GREETING = 'Kepada Yth.';

    public const DEFAULT_WHATSAPP_DESCRIPTION = 'Dengan penuh kebahagiaan kami mengundang Anda untuk menghadiri pernikahan kami.';

    public const WHATSAPP_LINK_LABEL = 'Silakan membuka undangan melalui:';

    public const DEFAULT_WHATSAPP_MESSAGE_TEMPLATE = self::DEFAULT_WHATSAPP_GREETING."\n{nama_tamu}\n\n".self::DEFAULT_WHATSAPP_DESCRIPTION."\n\n".self::WHATSAPP_LINK_LABEL."\n{link_undangan}";

    public const RESERVED_SLUGS = [
        'admin',
        'api',
        'assets',
        'build',
        'customer',
        'dashboard',
        'favicon-ico',
        'fonts',
        'form-pesanan',
        'images',
        'invitation-assets',
        'katalog',
        'live-chat',
        'login',
        'logout',
        'paket-harga',
        'pelanggan',
        'pembayaran',
        'pengaturan',
        'pemesanan',
        'pesanan',
        'preview-template',
        'preview-customer',
        'robots-txt',
        'storage',
        'template-undangan',
        'up',
    ];

    protected $fillable = [
        'template_id',
        'name',
        'slug',
        'groom_name',
        'bride_name',
        'status',
        'customer_access_code',
        'whatsapp_message_template',
    ];

    protected static function booted(): void
    {
        static::creating(function (Invitation $invitation): void {
            $invitation->customer_access_code ??= self::generateUniqueCustomerAccessCode();
        });
    }

    public static function generateUniqueCustomerAccessCode(): string
    {
        do {
            $accessCode = 'MEMOIRE-'.Str::upper(Str::random(8));
        } while (self::query()->where('customer_access_code', $accessCode)->exists());

        return $accessCode;
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(InvitationGuest::class);
    }

    public function whatsappMessageTemplate(): string
    {
        return $this->whatsapp_message_template ?: self::DEFAULT_WHATSAPP_MESSAGE_TEMPLATE;
    }

    public function whatsappGreeting(): string
    {
        if (! str_contains($this->whatsappMessageTemplate(), '{nama_tamu}')) {
            return self::DEFAULT_WHATSAPP_GREETING;
        }

        return trim(str($this->whatsappMessageTemplate())->before('{nama_tamu}')->toString()) ?: self::DEFAULT_WHATSAPP_GREETING;
    }

    public function whatsappDescription(): string
    {
        $template = $this->whatsappMessageTemplate();
        if (! str_contains($template, '{nama_tamu}') || ! str_contains($template, self::WHATSAPP_LINK_LABEL)) {
            return self::DEFAULT_WHATSAPP_DESCRIPTION;
        }

        $description = str($template)
            ->after('{nama_tamu}')
            ->before(self::WHATSAPP_LINK_LABEL)
            ->trim()
            ->toString();

        return $description ?: self::DEFAULT_WHATSAPP_DESCRIPTION;
    }

    public function whatsappMessageFor(string $guestName, string $guestUrl): string
    {
        return strtr($this->whatsappMessageTemplate(), [
            '{nama_tamu}' => $guestName,
            '{link_undangan}' => $guestUrl,
        ]);
    }

    public function uniqueGuestSlug(string $name, ?InvitationGuest $except = null): string
    {
        $baseSlug = Str::slug($name) ?: 'tamu';
        $slug = Str::limit($baseSlug, 100, '');
        $suffix = 2;

        while ($this->guests()
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->where('slug', $slug)
            ->exists()) {
            $suffixText = '-'.$suffix;
            $slug = Str::limit($baseSlug, 100 - strlen($suffixText), '').$suffixText;
            $suffix++;
        }

        return $slug;
    }
}
