@php
    use News\Address;
    use News\Words;

    $word = fn (string $key): string => Words::say('status', $key, $language, ['name' => $name]);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ $language === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex">
<title>{{ $word("$say.title") }}</title>
<style>{!! $style !!}</style>
</head>
<body>
<main class="short">
    <p class="name"><a href="{{ Address::page($language) }}">{{ $name }}</a></p>
    <h1>{{ $word("$say.title") }}</h1>
    <p class="intro">{{ $word("$say.text") }}</p>
    @if ($button !== null)
    <form method="post" action="{{ $button }}"><button type="submit">{{ $word("$say.button") }}</button></form>
    @endif
    <p class="back"><a href="{{ Address::page($language) }}">{{ $word('guest.back') }}</a></p>
</main>
</body>
</html>
