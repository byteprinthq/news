@php
    use News\Address;
    use News\StatusPage;
    use News\Words;

    $say = fn (string $key, array $names = []): string => Words::say('status', $key, $language, $names);
    $tone = ['good' => 'good', 'trouble' => 'bad', 'away' => 'bad', 'work' => 'work', 'unknown' => 'none'];
    $side = fn (string $one): string => $one === 'ar' ? 'rtl' : 'ltr';
    // What is wrong stands first, and the box stays small.
    $order = ['away' => 0, 'work' => 1, 'unknown' => 2, 'good' => 3];
    $things = collect($page['things'])->sortBy(fn (array $one): int => $order[$one['state']])->values();
    $notes = collect([...array_filter($page['troubles'], fn (array $note): bool => ! $note['solved'] && ! $note['over']), ...$page['work']])->take(3);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ $language === 'ar' ? 'rtl' : 'ltr' }}" class="{{ $look }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $say('title', ['name' => $name]) }}</title>
<style>{!! $style !!}</style>
</head>
<body>
<main>
    <h1><span class="dot {{ $tone[$page['state']] }}"></span>{{ $say("all.{$page['state']}") }}</h1>
    @foreach ($notes as $note)
    <p class="note"><span class="dot {{ $note['kind'] === 'trouble' ? 'bad' : 'work' }}"></span><span lang="{{ $note['language'] }}" dir="{{ $side($note['language']) }}">{{ $note['title'] }}</span></p>
    @if ($note['kind'] === 'work' && $note['start'] && $note['end'])<p class="when"><bdi>{{ StatusPage::time($note['start'], $language) }}</bdi> {{ $say('until') }} <bdi>{{ StatusPage::end($note['start'], $note['end'], $language) }}</bdi></p>@endif
    @endforeach
    @if ($things->isNotEmpty())
    <ul>
        @foreach ($things->take(8) as $one)<li><bdi>{{ $one['name'] }}</bdi><span class="state"><span class="dot {{ $tone[$one['state']] }}"></span>{{ $say("node.{$one['state']}") }}</span></li>@endforeach
    </ul>
    @endif
    <p class="foot"><a href="{{ Address::page($language) }}" target="_blank" rel="noopener">{{ $say('box.open') }}</a>@if ($things->count() > 8)<span>{{ $say('box.more', ['count' => $things->count() - 8]) }}</span>@endif</p>
</main>
</body>
</html>
