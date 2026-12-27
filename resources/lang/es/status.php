<?php

return [
    'title' => 'Estado de :name',
    'all' => [
        'good' => 'Todo funciona',
        'trouble' => 'Hay una avería',
        'work' => 'Hay trabajos previstos en curso',
        'unknown' => 'No hay mediciones recientes',
    ],
    'measured' => 'Actualizado:',
    'section' => [
        'troubles' => 'Averías',
        'past' => 'Resueltas',
        'work' => 'Trabajos previstos',
        'news' => 'Novedades',
        'nodes' => 'Los últimos 90 días',
    ],
    'kind' => [
        'info' => 'Información',
        'work' => 'Trabajos previstos',
        'trouble' => 'Avería',
        'good' => 'Buena noticia',
    ],
    'open' => 'Aún sin resolver',
    'planned' => 'Previsto',
    'running' => 'En curso',
    'step' => [
        'looking' => 'Lo estamos investigando',
        'found' => 'Causa encontrada',
        'watching' => 'Corregido, lo vigilamos',
        'solved' => 'Resuelto',
    ],
    'node' => [
        'good' => 'Funciona',
        'away' => 'No responde',
        'trouble' => 'Avería',
        'work' => 'Trabajos previstos',
        'unknown' => 'Sin medir',
    ],
    'days' => 'Respuestas en los últimos 90 días: :percent',
    'percent' => ':number %',
    'no_data' => 'Sin medir',
    'ago' => 'Hace 90 días',
    'today' => 'Hoy',
    'legend' => [
        'good' => 'Respondió',
        'bad' => 'No respondió',
        'work' => 'Trabajos previstos',
        'none' => 'Sin medir',
    ],
    'until' => 'a',
    'about' => 'Afecta a:',
    'more' => 'Más información',
    'feed' => 'Fuente Atom',
    'language' => 'Idioma',
    'panel' => 'Ir al panel',
    'empty' => 'No hay nada que contar.',
    'box' => [
        'open' => 'Página de estado',
        'more' => 'Más: :count',
    ],
    'guest' => [
        'head' => 'Recibirlo por correo',
        'email' => 'Tu dirección de correo',
        'ask' => 'Enviarme correos',
        'about' => 'Primero recibes un enlace y solo tras aceptar te llegan correos. Cada uno lleva un enlace para dejarlos.',
        'back' => 'A la página de estado',
        'sent' => [
            'title' => 'Mira tu buzón',
            'text' => 'Si esta dirección puede recibir nuestros correos, un enlace está en camino. Ábrelo en 48 horas. ¿No llegó nada? Mira en el correo no deseado o inténtalo de nuevo en una hora.',
        ],
        'wrong' => [
            'title' => 'Esto no es una dirección de correo',
            'text' => 'Vuelve atrás y revísala, por favor.',
        ],
        'busy' => [
            'title' => 'Demasiadas a la vez',
            'text' => 'Inténtalo de nuevo en una hora.',
        ],
        'confirm' => [
            'title' => '¿Quieres estos correos?',
            'text' => 'Recibirás los avisos de :name: problemas, trabajos previstos y otras notas de la página de estado.',
            'button' => 'Sí, envíenlos',
        ],
        'confirmed' => [
            'title' => 'Ya recibes los correos',
            'text' => 'A partir del próximo aviso. El enlace al final de cada correo lo termina.',
        ],
        'end' => [
            'title' => '¿No más correos?',
            'text' => 'Tu dirección se borra entonces de aquí.',
            'button' => 'Dejar los correos',
        ],
        'ended' => [
            'title' => 'Terminado',
            'text' => 'No recibirás más correos y tu dirección está borrada.',
        ],
        'gone' => [
            'title' => 'Este enlace ya no vale',
            'text' => 'Tiene más de 48 horas o la dirección ya no está en la lista. Entonces no se le envían correos.',
        ],
    ],
];
