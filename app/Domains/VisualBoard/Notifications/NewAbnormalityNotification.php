<?php

namespace App\Domains\VisualBoard\Notifications;

use App\Domains\VisualBoard\Models\Abnormality;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

class NewAbnormalityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public Abnormality $abnormality;

    public function __construct(Abnormality $abnormality)
    {
        $this->abnormality = $abnormality;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // Database notifications are dispatched in Filament-native schema by AbnormalityService
        // to avoid duplicate/incompatible notification rows in the Filament bell drawer.
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->abnormality->loadMissing('zone');

        $zone = $this->abnormality->zone;
        $zoneName = $zone !== null ? $zone->name : 'Unknown Zone';
        $foundDate = $this->abnormality->date_found->format('d M Y');
        $recipientName = property_exists($notifiable, 'name') || isset($notifiable->name)
            ? (string) $notifiable->name
            : 'Tim 5R';

        $url = Route::has('filament.admin.resources.abnormalities.edit')
            ? route('filament.admin.resources.abnormalities.edit', ['record' => $this->abnormality])
            : url('/admin/abnormalities/' . $this->abnormality->id . '/edit');

        return (new MailMessage)
            ->subject('Laporan Temuan (Abnormality) Baru: ' . $zoneName)
            ->greeting('Halo ' . $recipientName . '!')
            ->line('Sistem telah mencatat adanya temuan (abnormality) baru di area tanggung jawab Anda.')
            ->line('**Zona:** ' . $zoneName)
            ->line('**Tanggal Ditemukan:** ' . $foundDate)
            ->line('**Deskripsi Temuan:** ' . ($this->abnormality->problem_description ?: '-'))
            ->action('Lihat Detail Temuan', $url)
            ->line('Mohon segera ditindaklanjuti untuk mempertahankan standar 5R.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'abnormality_id' => $this->abnormality->id,
            'zone_id' => $this->abnormality->zone_id,
            'description' => $this->abnormality->problem_description,
        ];
    }
}
