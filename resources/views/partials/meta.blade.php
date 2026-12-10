{{--
    Link previews (Open Graph, X/Twitter) with fixed German texts; crawlers come without a user.
    Default image: public/og-image.png (1200×630). Pages may pass $title, $metaDescription, $metaImage (absolute URL,
    e.g. a published recipe's photo), $metaUrl (canonical) and $metaType (prefixed: includes share the parent's variables).
--}}
@php($metaDescription ??= 'Rezepte sammeln, teilen und planen: Kochbücher mit Familie und Freunden teilen und saisonal kochen.')
<meta property="og:type" content="{{ $metaType ?? 'website' }}">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:title" content="{{ $title ?? config('app.name') }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta name="description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ $metaUrl ?? url()->current() }}">
<meta property="og:locale" content="de_CH">
@if (! empty($metaImage))
    <meta property="og:image" content="{{ $metaImage }}">
@else
    <meta property="og:image" content="{{ url('/og-image.png') }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
@endif
<meta name="twitter:card" content="summary_large_image">
