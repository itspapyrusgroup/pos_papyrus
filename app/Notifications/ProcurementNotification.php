<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Notifikasi in-app (database). Hook WhatsApp/email dipasang lewat channel tambahan di fase berikutnya. */
class ProcurementNotification extends Notification
{
    public function __construct(
        private string $judul,
        private string $pesan,
        private string $url,
        private ?int $dokumenId = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'judul' => $this->judul,
            'pesan' => $this->pesan,
            'url' => $this->url,
            'dokumen_id' => $this->dokumenId,
        ];
    }
}
