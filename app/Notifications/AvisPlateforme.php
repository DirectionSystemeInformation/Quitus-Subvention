<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avis adressé à un utilisateur : affiché dans la cloche de la plateforme et,
 * si l'envoi est activé (config avis.courriel), envoyé aussi par courriel.
 *
 * Catégories : document, fiche, justification, session, ouverture, quitus, rappel, sauvegarde.
 * Ton : info, succes, alerte.
 */
class AvisPlateforme extends Notification
{
    /** @param list<string> $details lignes complémentaires (activités concernées…) */
    public function __construct(
        public string $categorie,
        public string $titre,
        public string $message,
        public ?string $url = null,
        public string $ton = 'info',
        public array $details = [],
    ) {}

    public function via(object $notifiable): array
    {
        return config('avis.courriel') && filled($notifiable->email ?? null) ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'categorie' => $this->categorie,
            'titre' => $this->titre,
            'message' => $this->message,
            'url' => $this->url,
            'ton' => $this->ton,
            'details' => $this->details,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courriel = (new MailMessage)
            ->subject($this->titre.' - '.config('app.name'))
            ->greeting('Bonjour '.($notifiable->federation_name ?: $notifiable->name).',')
            ->line($this->message);
        foreach ($this->details as $detail) {
            $courriel->line('• '.$detail);
        }
        if ($this->url) {
            $courriel->action('Ouvrir dans la plateforme', $this->url);
        }

        return $courriel->salutation("Cordialement,\nDirection du Sport de Haut Niveau");
    }
}
