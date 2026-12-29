<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/** Kanal notifikasi. Konfigurasi (token bot, password SMTP, URL) disimpan terenkripsi di config_enc. */
class NotifyChannel extends Model
{
    public const TYPES = ['telegram' => 'Telegram', 'email' => 'Email (SMTP)', 'webhook' => 'Webhook (WhatsApp gateway, n8n, dll.)', 'ntfy' => 'ntfy (alarm di aplikasi HP)'];

    /** Kolom konfigurasi per jenis; yang bertanda true adalah rahasia (tidak pernah ditampilkan ulang). */
    public const FIELDS = [
        'telegram' => ['bot_token' => true, 'chat_id' => false, 'ack_button' => false],
        'email' => ['host' => false, 'port' => false, 'security' => false, 'username' => false, 'password' => true, 'from' => false, 'to' => false],
        'webhook' => ['url' => false, 'secret' => true],
        'ntfy' => ['server' => false, 'topic' => false, 'token' => true, 'urgent_from' => false],
    ];

    protected $fillable = ['name', 'type', 'min_severity', 'delay_minutes', 'notify_resolve', 'to_oncall', 'site_id', 'enabled', 'template_open', 'template_resolve'];

    protected $hidden = ['config_enc'];

    protected function casts(): array
    {
        return ['notify_resolve' => 'boolean', 'to_oncall' => 'boolean', 'enabled' => 'boolean', 'delay_minutes' => 'integer'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'channel_id');
    }

    public function config(): array
    {
        return $this->config_enc ? (json_decode(Crypt::decryptString($this->config_enc), true) ?: []) : [];
    }

    public function setConfig(array $cfg): void
    {
        $this->config_enc = Crypt::encryptString(json_encode($cfg, JSON_UNESCAPED_SLASHES));
    }

    /** Konfigurasi aman untuk ditampilkan: rahasia diganti penanda. */
    public function publicConfig(): array
    {
        $cfg = $this->config();
        foreach (self::FIELDS[$this->type] ?? [] as $k => $secret) {
            if ($secret) {
                $cfg[$k] = ! empty($cfg[$k]) ? '••••••' : '';
            }
        }

        return $cfg;
    }

    public function target(): string
    {
        $c = $this->config();

        return match ($this->type) {
            'telegram' => 'chat ' . ($c['chat_id'] ?? '?') . (($c['ack_button'] ?? '') === '1' ? ', tombol ACK' : ''),
            'email' => $c['to'] ?? '?',
            'webhook' => parse_url($c['url'] ?? '', PHP_URL_HOST) ?: '?',
            'ntfy' => 'topik ' . ($c['topic'] ?? '?') . ' di ' . (parse_url($c['server'] ?? '', PHP_URL_HOST) ?: 'ntfy.sh'),
            default => '',
        };
    }
}
