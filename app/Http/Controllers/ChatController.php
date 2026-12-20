<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ChatController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Chat/Index');
    }

    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:1000',
            'history' => 'array|max:100',
            'history.*.role' => 'required|string|in:user,assistant',
            'history.*.content' => 'required|string|max:20000',
        ]);

        $messages = collect($validated['history'] ?? [])
            ->map(fn (array $entry): array => ['role' => $entry['role'], 'content' => $entry['content']])
            ->push(['role' => 'user', 'content' => $validated['message']])
            ->all();

        try {
            $response = Http::timeout(300)
                ->connectTimeout(30)
                ->post(config('telegram-agents.custom_api.url').'/chat', ['messages' => $messages]);

            if ($response->failed()) {
                Log::error('El asistente respondió con error', ['status' => $response->status()]);

                return $this->unavailable();
            }

            return response()->json(['response' => $response->body()]);
        } catch (Throwable $e) {
            Log::error('Error en chat: '.$e->getMessage());

            return $this->unavailable();
        }
    }

    private function unavailable(): JsonResponse
    {
        return response()->json([
            'response' => 'El asistente no está disponible por ahora. Si sigue así, avisale a un administrador.',
        ], 503);
    }
}
