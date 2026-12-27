<?php

return [
    'title' => 'Status von :name',
    'all' => [
        'good' => 'Alles läuft',
        'trouble' => 'Es gibt eine Störung',
        'work' => 'Geplante Arbeiten laufen',
        'unknown' => 'Zuletzt wurde nichts gemessen',
    ],
    'measured' => 'Stand',
    'section' => [
        'troubles' => 'Störungen',
        'past' => 'Behoben',
        'work' => 'Geplante Arbeiten',
        'news' => 'Neuigkeiten',
        'nodes' => 'Die letzten 90 Tage',
    ],
    'kind' => [
        'info' => 'Information',
        'work' => 'Geplante Arbeiten',
        'trouble' => 'Störung',
        'good' => 'Gute Nachricht',
    ],
    'open' => 'Noch nicht behoben',
    'planned' => 'Geplant',
    'running' => 'Läuft gerade',
    'step' => [
        'looking' => 'Wir untersuchen es',
        'found' => 'Ursache gefunden',
        'watching' => 'Behoben, wir beobachten es',
        'solved' => 'Behoben',
    ],
    'node' => [
        'good' => 'Läuft',
        'away' => 'Antwortet nicht',
        'trouble' => 'Störung',
        'work' => 'Geplante Arbeiten',
        'unknown' => 'Nicht gemessen',
    ],
    'days' => 'In den letzten 90 Tagen geantwortet: :percent',
    'percent' => ':number %',
    'no_data' => 'Nicht gemessen',
    'ago' => 'Vor 90 Tagen',
    'today' => 'Heute',
    'legend' => [
        'good' => 'Hat geantwortet',
        'bad' => 'Hat nicht geantwortet',
        'work' => 'Geplante Arbeiten',
        'none' => 'Nicht gemessen',
    ],
    'until' => 'bis',
    'about' => 'Betrifft:',
    'more' => 'Mehr erfahren',
    'feed' => 'Atom-Feed',
    'language' => 'Sprache',
    'panel' => 'Zum Panel',
    'empty' => 'Es gibt nichts zu berichten.',
    'box' => [
        'open' => 'Statusseite',
        'more' => 'Weitere: :count',
    ],
    'guest' => [
        'head' => 'Per E-Mail bekommen',
        'email' => 'Deine E-Mail-Adresse',
        'ask' => 'E-Mails schicken',
        'about' => 'Du bekommst zuerst einen Link und erst nach deinem Ja E-Mails. In jeder steht ein Link, der sie beendet.',
        'back' => 'Zur Statusseite',
        'sent' => [
            'title' => 'Sieh in dein Postfach',
            'text' => 'Wenn diese Adresse E-Mails von uns bekommen kann, ist ein Link unterwegs. Öffne ihn innerhalb von 48 Stunden. Nichts angekommen? Sieh im Spam nach oder versuche es in einer Stunde noch einmal.',
        ],
        'wrong' => [
            'title' => 'Das ist keine E-Mail-Adresse',
            'text' => 'Bitte geh zurück und sieh noch einmal nach.',
        ],
        'busy' => [
            'title' => 'Zu viele auf einmal',
            'text' => 'Bitte versuche es in einer Stunde noch einmal.',
        ],
        'confirm' => [
            'title' => 'Möchtest du diese E-Mails?',
            'text' => 'Du bekommst dann die Meldungen von :name: Störungen, geplante Arbeiten und anderes von der Statusseite.',
            'button' => 'Ja, bitte schicken',
        ],
        'confirmed' => [
            'title' => 'Du bekommst jetzt E-Mails',
            'text' => 'Ab der nächsten Meldung. Der Link am Ende jeder E-Mail beendet es.',
        ],
        'end' => [
            'title' => 'Keine E-Mails mehr?',
            'text' => 'Deine Adresse wird dann hier gelöscht.',
            'button' => 'E-Mails beenden',
        ],
        'ended' => [
            'title' => 'Beendet',
            'text' => 'Du bekommst keine E-Mails mehr, und deine Adresse ist gelöscht.',
        ],
        'gone' => [
            'title' => 'Dieser Link gilt nicht mehr',
            'text' => 'Er ist älter als 48 Stunden, oder die Adresse steht nicht mehr in der Liste. Dann gehen auch keine E-Mails dorthin.',
        ],
    ],
];
