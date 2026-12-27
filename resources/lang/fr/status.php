<?php

return [
    'title' => 'État de :name',
    'all' => [
        'good' => 'Tout fonctionne',
        'trouble' => 'Il y a une panne',
        'work' => 'Des travaux prévus sont en cours',
        'unknown' => 'Aucune mesure récente',
    ],
    'measured' => 'Mis à jour le',
    'section' => [
        'troubles' => 'Pannes',
        'past' => 'Résolues',
        'work' => 'Travaux prévus',
        'news' => 'Actualités',
        'nodes' => 'Les 90 derniers jours',
    ],
    'kind' => [
        'info' => 'Information',
        'work' => 'Travaux prévus',
        'trouble' => 'Panne',
        'good' => 'Bonne nouvelle',
    ],
    'open' => 'Pas encore résolu',
    'planned' => 'Prévu',
    'running' => 'En cours',
    'step' => [
        'looking' => 'Nous cherchons la cause',
        'found' => 'Cause trouvée',
        'watching' => 'Corrigé, nous surveillons',
        'solved' => 'Résolu',
    ],
    'node' => [
        'good' => 'Fonctionne',
        'away' => 'Ne répond pas',
        'trouble' => 'Panne',
        'work' => 'Travaux prévus',
        'unknown' => 'Non mesuré',
    ],
    'days' => 'Réponses sur les 90 derniers jours : :percent',
    'percent' => ':number %',
    'no_data' => 'Non mesuré',
    'ago' => 'Il y a 90 jours',
    'today' => 'Aujourd’hui',
    'legend' => [
        'good' => 'A répondu',
        'bad' => 'N’a pas répondu',
        'work' => 'Travaux prévus',
        'none' => 'Non mesuré',
    ],
    'until' => 'au',
    'about' => 'Concerne :',
    'more' => 'En savoir plus',
    'feed' => 'Flux Atom',
    'language' => 'Langue',
    'panel' => 'Vers le panneau',
    'empty' => 'Rien à signaler.',
    'box' => [
        'open' => 'Page d’état',
        'more' => 'Autres : :count',
    ],
    'guest' => [
        'head' => 'Recevoir par e-mail',
        'email' => 'Votre adresse e-mail',
        'ask' => 'M’envoyer des e-mails',
        'about' => 'Vous recevez d’abord un lien, puis des e-mails seulement après votre accord. Chacun contient un lien pour y mettre fin.',
        'back' => 'Vers la page d’état',
        'sent' => [
            'title' => 'Regardez votre boîte de réception',
            'text' => 'Si cette adresse peut recevoir nos e-mails, un lien est en route. Ouvrez-le dans les 48 heures. Rien reçu ? Regardez dans les indésirables ou réessayez dans une heure.',
        ],
        'wrong' => [
            'title' => 'Ce n’est pas une adresse e-mail',
            'text' => 'Revenez en arrière et vérifiez-la, s’il vous plaît.',
        ],
        'busy' => [
            'title' => 'Trop de demandes à la fois',
            'text' => 'Veuillez réessayer dans une heure.',
        ],
        'confirm' => [
            'title' => 'Voulez-vous ces e-mails ?',
            'text' => 'Vous recevrez alors les annonces de :name : pannes, travaux prévus et autres notes de la page d’état.',
            'button' => 'Oui, envoyez-les',
        ],
        'confirmed' => [
            'title' => 'Vous recevez maintenant les e-mails',
            'text' => 'À partir de la prochaine annonce. Le lien à la fin de chaque e-mail y met fin.',
        ],
        'end' => [
            'title' => 'Plus d’e-mails ?',
            'text' => 'Votre adresse est alors supprimée ici.',
            'button' => 'Arrêter les e-mails',
        ],
        'ended' => [
            'title' => 'C’est terminé',
            'text' => 'Vous ne recevrez plus d’e-mails, et votre adresse est supprimée.',
        ],
        'gone' => [
            'title' => 'Ce lien n’est plus valable',
            'text' => 'Il a plus de 48 heures, ou l’adresse n’est plus dans la liste. Aucun e-mail ne lui est alors envoyé.',
        ],
    ],
];
