@php
    use News\Address;
    use News\Markdown;
    use News\StatusPage;
    use News\Words;

    $rtl = $language === 'ar';
    $say = fn (string $key, array $names = []): string => Words::say('status', $key, $language, $names);
    $time = fn (string $at, bool $day = false): string => StatusPage::time($at, $language, $day);
    $names = ['en' => 'English', 'ar' => 'العربية', 'de' => 'Deutsch', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский', 'zh-Hans' => '简体中文'];
    $tone = ['good' => 'good', 'trouble' => 'bad', 'away' => 'bad', 'work' => 'work', 'unknown' => 'none'];
    $comma = $rtl ? '،' : ($language === 'zh-Hans' ? '、' : ',');
    $side = fn (string $one): string => $one === 'ar' ? 'rtl' : 'ltr';
    $percent = fn (?float $value): string => $value === null ? $say('no_data') : $say('percent', ['number' => StatusPage::number($value, $language)]);
    // First what is wrong now, then each node, and what is solved at the end.
    $solved = fn (array $note): bool => $note['solved'] || $note['over'];
    $sections = array_filter(['troubles' => array_filter($page['troubles'], fn (array $note): bool => ! $solved($note)), 'work' => $page['work'], 'nodes' => $page['things'], 'news' => $page['news'], 'past' => array_filter($page['troubles'], $solved)]);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title>{{ $say('title', ['name' => $name]) }}</title>
<meta name="description" content="{{ $say("all.{$page['state']}") }}">
<link rel="canonical" href="{{ Address::page($language) }}">
<link rel="alternate" type="application/atom+xml" href="{{ Address::to('/status/feed.atom') }}?lang={{ $language }}" title="{{ $say('feed') }}">
<style>{!! $style !!}</style>
</head>
<body>
<main>
<header>
    <p class="name"><a href="{{ Address::to('/') }}">{{ $name }}</a></p>
    <h1><span class="dot {{ $tone[$page['state']] }}"></span>{{ $say("all.{$page['state']}") }}</h1>
    @if ($intro !== '')<p class="intro"><bdi>{{ $intro }}</bdi></p>@endif
    <p class="quiet">{{ $say('measured') }} <time datetime="{{ $page['measured'] }}"><bdi>{{ $time($page['measured']) }}</bdi></time> <bdi>({{ config('app.timezone', 'UTC') }})</bdi></p>
</header>

@foreach ($sections as $section => $notes)
@if ($section === 'nodes')
<section aria-labelledby="nodes">
    <h2 id="nodes">{{ $say('section.nodes') }}</h2>
    @foreach (collect($page['things'])->groupBy('group') as $group => $things)
    @if ($group !== '')<h3 class="group"><bdi>{{ $group }}</bdi></h3>@endif
    @foreach ($things as $node)
    @php $count = count($node['days']); @endphp
    <div class="node">
        @if ($group !== '')<h4><bdi>{{ $node['name'] }}</bdi></h4>@else<h3><bdi>{{ $node['name'] }}</bdi></h3>@endif
        <p class="state"><span class="dot {{ $tone[$node['state']] }}"></span>{{ $say("node.{$node['state']}") }}</p>
        <svg viewBox="0 0 {{ $count * 6 - 2 }} 32" preserveAspectRatio="none" role="img" aria-label="{{ $say('days', ['percent' => $percent($node['percent'])]) }}">
            @foreach ($node['days'] as $n => $day)
            @php
                $x = ($rtl ? $count - 1 - $n : $n) * 6;
                $bad = $day['percent'] === null ? 0 : min(32, max($day['missed'] > 0 ? 6 : 0, (int) round((100 - $day['percent']) * 0.32)));
                $class = $day['percent'] === null ? ($day['work'] > 0 ? 'work' : 'none') : 'good';
                $told = $time($day['day'].' 12:00', true).': '.($day['percent'] === null && $day['work'] > 0 ? $say('node.work') : $percent($day['percent']));
            @endphp
            <g><title>{{ $told }}</title><rect class="{{ $class }}" x="{{ $x }}" y="0" width="4" height="32" rx="1.5"/>@if ($bad)<rect class="bad" x="{{ $x }}" y="{{ 32 - $bad }}" width="4" height="{{ $bad }}" rx="1.5"/>@endif</g>
            @endforeach
        </svg>
        <p class="scale quiet"><span>{{ $say('ago') }}</span><span>{{ $percent($node['percent']) }}</span><span>{{ $say('today') }}</span></p>
    </div>
    @endforeach
    @endforeach
    <p class="legend quiet"><span><span class="dot good"></span>{{ $say('legend.good') }}</span><span><span class="dot bad"></span>{{ $say('legend.bad') }}</span><span><span class="dot work"></span>{{ $say('legend.work') }}</span><span><span class="dot none"></span>{{ $say('legend.none') }}</span></p>
</section>
@else
<section aria-labelledby="{{ $section }}">
    <h2 id="{{ $section }}">{{ $say("section.$section") }}</h2>
    @foreach ($notes as $note)
    @php
        $calm = $solved($note);
        $words = $note['kind'] === 'trouble' ? ($calm ? $say('step.solved') : $say('open')) : ($note['kind'] === 'work' ? ($note['running'] ? $say('running') : $say('planned')) : $say("kind.{$note['kind']}"));
        $dot = $calm ? 'good' : ['trouble' => 'bad', 'work' => 'work', 'good' => 'good', 'info' => 'info'][$note['kind']];
    @endphp
    <article id="note-{{ $note['id'] }}">
        <p class="state"><span class="dot {{ $dot }}"></span>{{ $words }}@if ($note['tags'])<span class="tags">@foreach ($note['tags'] as $tag)<span><bdi>{{ $tag }}</bdi></span>@endforeach</span>@endif</p>
        <h3 lang="{{ $note['language'] }}" dir="{{ $side($note['language']) }}">{{ $note['title'] }}</h3>
        @if ($note['kind'] === 'work' && $note['start'] && $note['end'])
        <p class="when"><time datetime="{{ $note['start'] }}"><bdi>{{ $time($note['start']) }}</bdi></time> {{ $say('until') }} <time datetime="{{ $note['end'] }}"><bdi>{{ StatusPage::end($note['start'], $note['end'], $language) }}</bdi></time></p>
        @endif
        @if ($note['about'])<p class="quiet">{{ $say('about') }} @foreach ($note['about'] as $n => $one)<bdi>{{ $one }}</bdi>@if ($n < count($note['about']) - 1){{ $comma }}@endif @endforeach</p>@endif
        @if ($note['updates'])
        <ol class="steps">
            @foreach ($note['updates'] as $one)
            <li><p><strong>{{ $say("step.{$one['state']}") }}</strong> <time class="quiet" datetime="{{ $one['at'] }}"><bdi>{{ $time($one['at']) }}</bdi></time></p>
            @if ($one['text'] !== '')<div class="text" lang="{{ $one['language'] }}" dir="{{ $side($one['language']) }}">{!! Markdown::html($one['text']) !!}</div>@endif</li>
            @endforeach
        </ol>
        @endif
        @if ($note['text'] !== '')<div class="text" lang="{{ $note['language'] }}" dir="{{ $side($note['language']) }}">{!! Markdown::html($note['text']) !!}</div>@endif
        <p class="foot">@if ($note['link'])<a href="{{ $note['link'] }}" rel="noopener noreferrer">{{ $note['link_text'] !== '' ? $note['link_text'] : $say('more') }}</a>@endif
        @if ($note['kind'] !== 'work')<time class="quiet" datetime="{{ $note['began'] }}"><bdi>{{ $time($note['began']) }}</bdi></time>@endif</p>
    </article>
    @endforeach
</section>
@endif
@endforeach


@if (! $sections)<p class="empty">{{ $say('empty') }}</p>@endif

@if ($guests)
<section aria-labelledby="mail">
    <h2 id="mail">{{ $say('guest.head') }}</h2>
    <form class="mail card" method="post" action="{{ Address::to('/status/mail') }}?lang={{ $language }}">
        <div>
            <label for="email">{{ $say('guest.email') }}</label>
            <div class="row"><input id="email" type="email" name="email" maxlength="191" autocomplete="email" dir="ltr" required><button type="submit">{{ $say('guest.ask') }}</button></div>
            <p class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></p>
            <p class="quiet">{{ $say('guest.about') }}</p>
        </div>
    </form>
</section>
@endif

<footer>
    <nav aria-label="{{ $say('language') }}">@foreach ($names as $code => $own)<a href="{{ Address::to('/status') }}?lang={{ $code }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($code === $language) aria-current="true" @endif><bdi>{{ $own }}</bdi></a>@endforeach</nav>
    <p><a href="{{ Address::to('/status/feed.atom') }}?lang={{ $language }}">{{ $say('feed') }}</a> <a href="{{ Address::to('/status/status.json') }}?lang={{ $language }}">JSON</a> <a href="{{ Address::to('/') }}">{{ $say('panel') }}</a></p>
</footer>
</main>
</body>
</html>
