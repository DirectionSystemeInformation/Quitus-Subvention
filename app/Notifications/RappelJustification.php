<?php

namespace App\Notifications;

use App\Support\DelaiJustification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Rappel à une fédération : des activités déclarées attendent leurs pièces justificatives
 * et l'échéance approche (7 jours avant, puis la veille).
 */
class RappelJustification extends Notification
{
    /** @param Collection<int, \App\Models\FederationActivity> $activites */
    public function __construct(public Collection $activites)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $premiere = $this->activites->sortBy(fn ($a) => DelaiJustification::echeance($a))->first();
        $echeance = DelaiJustification::echeance($premiere);
        $jours = DelaiJustification::etat($premiere)['jours'];
        $quand = match (true) {
            $jours <= 0 => "aujourd'hui",
            $jours === 1 => 'demain',
            default => 'dans '.$jours.' jours',
        };
        $nombre = $this->activites->count();

        $message = (new MailMessage)
            ->subject('Rappel : pièces justificatives attendues avant le '.$echeance->format('d/m/Y').' - '.config('app.name'))
            ->greeting('Bonjour '.($notifiable->federation_name ?: $notifiable->name).',')
            ->line($nombre === 1
                ? "Une activité déclarée attend encore ses pièces justificatives. Le délai expire {$quand}, le {$echeance->format('d/m/Y')}."
                : "{$nombre} activités déclarées attendent encore leurs pièces justificatives. Le premier délai expire {$quand}, le {$echeance->format('d/m/Y')}.");

        foreach ($this->activites->sortBy(fn ($a) => DelaiJustification::echeance($a)) as $activite) {
            $message->line('• '.$activite->designation.' ('.$activite->year.') : au plus tard le '
                .DelaiJustification::echeance($activite)->format('d/m/Y'));
        }

        return $message
            ->action($nombre === 1 ? "Compléter l'activité" : 'Voir mes activités', $nombre === 1
                ? route('activities.show', $premiere)
                : route('activities.index', ['statut' => 'a_faire']))
            ->line("Joignez vos pièces puis soumettez l'activité à la DGF. Passé ce délai, l'activité ne pourra plus être complétée ni soumise.")
            ->salutation("Cordialement,\nDirection des Sports de Haut Niveau");
    }
}
