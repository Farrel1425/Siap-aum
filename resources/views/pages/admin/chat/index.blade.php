@extends('layouts.dashboard.dashboard-base')

@section('content')
<div class="page-heading">
    <h1>Chat Layanan</h1>
    <p class="text-muted">Percakapan dari pengunjung landing page.</p>
</div>

<div class="row g-4" data-operator-chat>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Percakapan</strong></div>
            <div class="list-group list-group-flush">
                @forelse ($sessions as $session)
                    <button type="button" class="list-group-item list-group-item-action text-start" data-chat-session="{{ $session->id }}">
                        <strong>{{ $session->name }}</strong>
                        <small class="d-block text-muted">{{ $session->email }} · {{ $session->messages_count }} pesan</small>
                    </button>
                @empty
                    <div class="p-4 text-muted">Belum ada percakapan.</div>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong data-chat-title>Pilih percakapan</strong></div>
            <div class="card-body" style="min-height:360px;max-height:520px;overflow-y:auto" data-operator-messages>
                <p class="text-muted">Pilih pengunjung untuk melihat pesan.</p>
            </div>
            <form class="card-footer bg-white d-flex gap-2" data-operator-form hidden>
                @csrf
                <input class="form-control" name="message" maxlength="2000" placeholder="Tulis balasan..." required>
                <button class="btn btn-primary" type="submit">Kirim</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-operator-chat]');
    if (!root) return;
    const messages = root.querySelector('[data-operator-messages]');
    const form = root.querySelector('[data-operator-form]');
    const input = form.querySelector('input[name="message"]');
    const title = root.querySelector('[data-chat-title]');
    let sessionId = null;
    const escapeHtml = (value) => String(value).replace(/[&<>'"]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]));
    const load = async () => {
        if (!sessionId) return;
        const response = await fetch(`/dashboard/chat/${sessionId}/messages`, {headers: {Accept: 'application/json'}});
        if (!response.ok) return;
        const data = await response.json();
        messages.innerHTML = data.map((item) => `<div class="mb-3 ${item.sender_type === 'operator' ? 'text-end' : ''}"><span class="d-inline-block p-2 rounded bg-light">${escapeHtml(item.message)}</span><small class="d-block text-muted">${escapeHtml(item.sender_name || 'Pengunjung')}</small></div>`).join('') || '<p class="text-muted">Belum ada pesan.</p>';
        messages.scrollTop = messages.scrollHeight;
    };
    root.querySelectorAll('[data-chat-session]').forEach((button) => button.addEventListener('click', () => {
        sessionId = button.dataset.chatSession;
        title.textContent = button.querySelector('strong').textContent;
        form.hidden = false;
        load();
    }));
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!sessionId || !input.value.trim()) return;
        const response = await fetch(`/dashboard/chat/${sessionId}/messages`, {method:'POST', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''}, body:JSON.stringify({message:input.value.trim()})});
        if (response.ok) { input.value = ''; await load(); }
    });
    window.setInterval(load, 5000);
});
</script>
@endpush
