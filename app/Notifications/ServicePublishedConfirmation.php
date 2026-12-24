<?php

namespace App\Notifications;

use App\Models\Service;
use App\Support\ServiceImageStorage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class ServicePublishedConfirmation extends Notification
{
    public function __construct(private readonly Collection $services) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->services->count();
        $single = $count === 1;
        $heading = $single ? 'Anunțul tău a fost publicat' : "Ai publicat {$count} anunțuri pe iaAuto.ro";
        $items = $this->services->map(function (Service $service) use ($single) {
            $photos = count(ServiceImageStorage::listingImages($service->images));
            $label = trim($service->brandRel?->name.' '.$service->modelRel?->name) ?: $service->title;

            return [
                'label' => $label,
                'price' => $service->price_value > 0
                    ? number_format($service->price_value, 0, ',', '.').' '.$service->currency : null,
                'photo' => $single && $photos ? $service->card_image_url : null,
                'photos' => $photos,
                'url' => $service->public_url,
                'edit' => route('services.edit', ['id' => $service->id, 'pas' => 'poze']),
            ];
        });

        return (new MailMessage)->subject($heading)->view([
            'html' => 'emails.service-published', 'text' => 'emails.service-published-text',
        ], [
            'user' => $notifiable, 'heading' => $heading, 'items' => $items, 'single' => $single,
            'action' => $single ? 'Vezi anunțul' : 'Deschide anunțurile active',
            'actionUrl' => $single ? $items->first()['url'] : route('account.index', ['tab' => 'anunturi']),
        ]);
    }
}
