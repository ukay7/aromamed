<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Aroma Med Spa · Workspace</title>
    <link rel="icon" type="image/png" href="{{ asset('images/brand/aroma-icon-32.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Manrope:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('vendor/smartadmin/css/vendors.bundle.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/smartadmin/css/app.bundle.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/smartadmin/css/fa-solid.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/smartadmin/css/miscellaneous/fullcalendar/fullcalendar.bundle.css') }}">
    <link rel="stylesheet" href="{{ asset('css/clinic.css') }}?v={{ filemtime(public_path('css/clinic.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/branches.css') }}?v={{ filemtime(public_path('css/branches.css')) }}">
    @include('partials.branch-theme')
    <link rel="stylesheet" href="{{ asset('css/signature.css') }}?v={{ filemtime(public_path('css/signature.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/aroma-forms.css') }}?v={{ filemtime(public_path('css/aroma-forms.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}?v={{ filemtime(public_path('css/workspace.css')) }}">
</head>
<body>
<a class="skip-link" href="#content">Skip to content</a>
<div class="workspace">
    <aside class="clinic-sidebar" id="sidebar" aria-label="Main navigation">
        <a class="brand" href="/admin" data-route="dashboard">@include('partials.brand-mark')<span>AROMA<small>Med Spa</small></span></a>
        <div class="location-card"><div class="branch-control"><label for="branch-selector">Branch</label><select id="branch-selector" aria-label="Switch branch"></select></div></div>
        <label class="menu-search"><i class="fas fa-search" aria-hidden="true"></i><input id="module-search" type="search" placeholder="Search menu" aria-label="Search menu" autocomplete="off" spellcheck="false"><kbd aria-hidden="true">/</kbd></label>
        <p class="menu-none" id="menu-none" role="status" hidden></p>
        <nav id="navigation" aria-label="Clinic modules"><div class="nav-loading">Loading your workspace…</div></nav>
        <div class="sidebar-bottom"><a href="/book" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> Customer booking <span>↗</span></a><div class="profile"><span class="avatar">CO</span><span><strong id="profile-name">Clinic owner</strong><small id="profile-role">Workspace</small></span><form method="post" action="/logout">@csrf<button class="icon-button" title="Sign out" aria-label="Sign out"><i class="fas fa-sign-out-alt"></i></button></form></div></div>
    </aside>
    <button class="sidebar-scrim" id="sidebar-scrim" aria-label="Close navigation"></button>
    <div class="clinic-main">
        <header class="topbar"><div class="breadcrumb-line"><button class="icon-button mobile-menu" id="menu-toggle" aria-label="Toggle navigation"><i class="fas fa-bars"></i></button><span>Workspace</span><span class="slash">/</span><strong id="breadcrumb">Overview</strong></div><div class="topbar-actions"><span class="today" id="today-label"></span><span class="avatar small">CO</span></div></header>
        <main id="content" tabindex="-1"><div class="loading-state"><span class="spinner-border"></span><p>Preparing your clinic workspace…</p></div></main>
        <footer class="workspace-footer"><span>Aroma Med Spa</span><span id="footer-timezone"></span></footer>
    </div>
</div>
<dialog id="editor" class="editor-dialog" aria-labelledby="editor-title"><header class="dialog-header"><div><span class="eyebrow" id="editor-eyebrow">CLINIC WORKSPACE</span><h2 id="editor-title"></h2></div><button class="icon-button" id="close-editor" aria-label="Close dialog"><i class="fas fa-times"></i></button></header><div id="editor-body"></div></dialog>
<div id="toast-region" aria-live="polite"></div>
<script src="{{ asset('vendor/smartadmin/js/vendors.bundle.js') }}"></script>
<script src="{{ asset('vendor/smartadmin/js/miscellaneous/fullcalendar/fullcalendar.bundle.js') }}"></script>
<script src="{{ asset('js/signature-pad.js') }}?v={{ filemtime(public_path('js/signature-pad.js')) }}" defer></script><script src="{{ asset('js/searchable-select.js') }}?v={{ filemtime(public_path('js/searchable-select.js')) }}" defer></script><script src="{{ asset('js/theme-settings.js') }}?v={{ filemtime(public_path('js/theme-settings.js')) }}" defer></script><script src="{{ asset('js/aroma-forms.js') }}?v={{ filemtime(public_path('js/aroma-forms.js')) }}" defer></script><script src="{{ asset('js/clinic-plus.js') }}?v={{ filemtime(public_path('js/clinic-plus.js')) }}" defer></script><script src="{{ asset('js/client-import.js') }}?v={{ filemtime(public_path('js/client-import.js')) }}" defer></script><script src="{{ asset('js/clinic.js') }}?v={{ filemtime(public_path('js/clinic.js')) }}" defer></script>
</body></html>
