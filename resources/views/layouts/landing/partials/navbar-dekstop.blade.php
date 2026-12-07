<nav class="sa-navbar" aria-label="Navigasi utama">
    <a class="sa-brand" href="{{ route('home') }}">
        <img src="{{ asset('assets/images/logo-tabanan.png') }}" alt="Logo Kabupaten Tabanan">
        <img class="sa-brand__siapaum" src="{{ asset('assets/images/logo-siapaum.png') }}" alt="Logo SIAP AUM">
        <span>Siap Aum</span>
    </a>
    <div class="sa-navbar__links">
        <a class="is-active" href="{{ route('home') }}#home">Home</a>
        <a href="{{ route('home') }}#tentang">Tentang</a>
        <a href="{{ route('home') }}#rekap">Rekap</a>
        <a href="{{ route('home') }}#panduan">Panduan</a>
        <a href="{{ route('home') }}#kenapa">Kenapa Siap Aum</a>
        <a href="{{ route('home') }}#kontak">Kontak</a>
    </div>
    @auth
        <a class="sa-navbar__login" href="{{ route('dashboard') }}">Dashboard</a>
    @else
        <a class="sa-navbar__login" href="{{ route('login.index') }}">Login</a>
    @endauth
</nav>
