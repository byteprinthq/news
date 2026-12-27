<?php

return [
    'title' => ':name status',
    'all' => [
        'good' => 'Everything works',
        'trouble' => 'There is trouble',
        'work' => 'Planned work is going on',
        'unknown' => 'Nothing was measured lately',
    ],
    'measured' => 'As of',
    'section' => [
        'troubles' => 'Trouble',
        'past' => 'Solved',
        'work' => 'Planned work',
        'news' => 'News',
        'nodes' => 'Last 90 days',
    ],
    'kind' => [
        'info' => 'Information',
        'work' => 'Planned work',
        'trouble' => 'Trouble',
        'good' => 'Good news',
    ],
    'open' => 'Not solved yet',
    'planned' => 'Planned',
    'running' => 'Going on now',
    'step' => [
        'looking' => 'We are looking into it',
        'found' => 'Cause found',
        'watching' => 'Fixed, we are watching',
        'solved' => 'Solved',
    ],
    'node' => [
        'good' => 'Works',
        'away' => 'Does not answer',
        'trouble' => 'Trouble',
        'work' => 'Planned work',
        'unknown' => 'Not measured',
    ],
    'days' => 'Answered in the last 90 days: :percent',
    'percent' => ':number%',
    'no_data' => 'Not measured',
    'ago' => '90 days ago',
    'today' => 'Today',
    'legend' => [
        'good' => 'Answered',
        'bad' => 'Did not answer',
        'work' => 'Planned work',
        'none' => 'Not measured',
    ],
    'until' => 'to',
    'about' => 'Concerns:',
    'more' => 'Learn more',
    'feed' => 'Atom feed',
    'language' => 'Language',
    'panel' => 'To the panel',
    'empty' => 'There is nothing to report.',
    'box' => [
        'open' => 'Status page',
        'more' => 'More: :count',
    ],
    'guest' => [
        'head' => 'Get it by email',
        'email' => 'Your email address',
        'ask' => 'Send me emails',
        'about' => 'You get a link first and only emails after you said yes. Each one has a link that ends them.',
        'back' => 'To the status page',
        'sent' => [
            'title' => 'Look into your mailbox',
            'text' => 'If this address can get emails from us, a link is on its way. Open it within 48 hours. Nothing came? Look among the unwanted mail, or try again in an hour.',
        ],
        'wrong' => [
            'title' => 'This is no email address',
            'text' => 'Go back and look at it again, please.',
        ],
        'busy' => [
            'title' => 'Too many at once',
            'text' => 'Please try again in an hour.',
        ],
        'confirm' => [
            'title' => 'Do you want these emails?',
            'text' => 'You then get the news of :name: trouble, planned work and other notes from the status page.',
            'button' => 'Yes, send them',
        ],
        'confirmed' => [
            'title' => 'You get the emails now',
            'text' => 'From the next note on. The link at the end of every email ends it.',
        ],
        'end' => [
            'title' => 'No more emails?',
            'text' => 'Your address is then deleted here.',
            'button' => 'End the emails',
        ],
        'ended' => [
            'title' => 'It is over',
            'text' => 'You get no more emails, and your address is deleted.',
        ],
        'gone' => [
            'title' => 'This link is used up',
            'text' => 'It is older than 48 hours, or the address is not in the list any more. Then no emails go to it.',
        ],
    ],
];
