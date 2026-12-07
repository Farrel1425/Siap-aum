@php($chatAuthenticated = session()->has('chat_session_id'))

<div class="sa-chat" id="chat" style="position:fixed;right:1rem;bottom:1rem;left:auto;top:auto;z-index:2000" data-chat-widget data-chat-authenticated="{{ $chatAuthenticated ? 'true' : 'false' }}">
    <button class="sa-chat__toggle" type="button" data-chat-toggle aria-controls="chat-panel" aria-expanded="false">
        <span class="sa-chat__toggle-icon" aria-hidden="true">💬</span>
        <span>Tanya layanan</span>
    </button>

    <section class="sa-chat__panel" id="chat-panel" data-chat-panel aria-label="Chat layanan SIAP AUM" hidden>
        <header class="sa-chat__header">
            <div>
                <strong>Chat SIAP AUM</strong>
                <small>Informasi layanan perizinan</small>
            </div>
            <button class="sa-chat__close" type="button" data-chat-close aria-label="Tutup chat">×</button>
        </header>

        <div class="sa-chat__body">
            <div class="sa-chat__intro" data-chat-intro>
                <p>Silakan masuk dengan akun Google agar percakapan dapat tersimpan.</p>
                <a class="sa-chat__google" href="{{ route('chat.google.redirect') }}">
                    <span aria-hidden="true">G</span> Masuk dengan Google
                </a>
            </div>
            <div class="sa-chat__messages" data-chat-messages hidden></div>
            <p class="sa-chat__status" data-chat-status role="status"></p>
        </div>

        <form class="sa-chat__form" data-chat-form hidden>
            @csrf
            <label class="visually-hidden" for="chat-message">Pesan</label>
            <input id="chat-message" name="message" type="text" maxlength="2000" placeholder="Tulis pesan..." autocomplete="off" required>
            <button type="submit" aria-label="Kirim pesan">➤</button>
        </form>
    </section>
</div>
