<?php

namespace App\Http\Controllers;

use App\Models\ChatSession;
use App\Models\ChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;

class ChatController extends Controller
{
    public function redirectToGoogle(): RedirectResponse
    {
        abort_unless(config('services.google.client_id'), 503, 'Login Google untuk chat belum dikonfigurasi.');

        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        $googleUser = Socialite::driver('google')->user();
        $session = ChatSession::updateOrCreate(
            ['google_id' => $googleUser->getId()],
            [
                'name' => $googleUser->getName() ?: $googleUser->getEmail(),
                'email' => $googleUser->getEmail(),
                'avatar_url' => $googleUser->getAvatar(),
                'last_seen_at' => now(),
            ],
        );

        $request->session()->put('chat_session_id', $session->id);

        return redirect()->to(url('/#chat'));
    }

    public function messages(Request $request): JsonResponse
    {
        $session = $this->session($request);
        $messages = $session->messages()->latest()->limit(100)->get()->reverse()->values();

        return response()->json($messages->map(fn ($message) => [
            'id' => $message->id,
            'message' => $message->message,
            'sender_type' => $message->sender_type,
            'created_at' => $message->created_at?->toIso8601String(),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $session = $this->session($request);
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        $message = $session->messages()->create([
            'sender_type' => 'guest',
            'message' => trim($data['message']),
        ]);
        $session->update(['last_seen_at' => now()]);

        return response()->json([
            'id' => $message->id,
            'message' => $message->message,
            'sender_type' => $message->sender_type,
            'created_at' => $message->created_at?->toIso8601String(),
        ], 201);
    }

    public function operatorIndex(): View
    {
        $sessions = ChatSession::with(['messages' => fn ($query) => $query->latest()->limit(1)])
            ->withCount('messages')
            ->latest('last_seen_at')
            ->paginate(20);

        return view('pages.admin.chat.index', compact('sessions'));
    }

    public function operatorMessages(ChatSession $chatSession): JsonResponse
    {
        return response()->json($chatSession->messages()->with('senderUser:id,name')->oldest()->limit(200)->get()->map(fn ($message) => [
            'id' => $message->id,
            'message' => $message->message,
            'sender_type' => $message->sender_type,
            'sender_name' => $message->senderUser?->name,
            'created_at' => $message->created_at?->toIso8601String(),
        ]));
    }

    public function operatorReply(Request $request, ChatSession $chatSession): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);
        $message = $chatSession->messages()->create([
            'sender_type' => 'operator',
            'sender_user_id' => $request->user()->id,
            'message' => trim($data['message']),
        ]);
        $chatSession->update(['last_seen_at' => now()]);

        return response()->json(['id' => $message->id, 'message' => $message->message], 201);
    }

    private function session(Request $request): ChatSession
    {
        $id = $request->session()->get('chat_session_id');
        abort_unless($id, 401, 'Silakan masuk dengan Google untuk menggunakan chat.');

        return ChatSession::findOrFail($id);
    }
}
