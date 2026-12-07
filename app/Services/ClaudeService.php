<?php
// Pfad: app/Services/ClaudeService.php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Zentraler Zugriff auf die Claude API.
 *
 * Modellwahl:
 * - ANTHROPIC_MODEL in .env gesetzt  → dieses Modell wird fest verwendet
 * - ANTHROPIC_MODEL leer/nicht da    → neuestes Modell der Familie (Standard: sonnet)
 *                                      wird über /v1/models ermittelt und 24 h gecacht
 * - Antwortet die API mit 404 (Modell abgeschaltet) → Cache leeren, neu wählen,
 *   Anfrage einmal automatisch wiederholen
 * - Modellliste nicht erreichbar → ANTHROPIC_FALLBACK_MODEL
 */
class ClaudeService
{
    private const API_URL     = 'https://api.anthropic.com/v1';
    private const API_VERSION = '2023-06-01';
    private const CACHE_KEY   = 'claude.auto_model';
    private const CACHE_TTL   = 86400; // 24 Stunden

    private ?string $apiKey;

    public function __construct()
    {
        $this->apiKey = config('services.anthropic.api_key');
    }

    public function hasApiKey(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * Das Modell, das aktuell verwendet wird.
     */
    public function model(): string
    {
        $fixed = config('services.anthropic.model');

        return !empty($fixed) ? $fixed : $this->autoModel();
    }

    /**
     * Neuestes verfügbares Modell der eingestellten Familie (gecacht).
     */
    public function autoModel(bool $refresh = false): string
    {
        if ($refresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (!empty($cached)) {
            return $cached;
        }

        $model = $this->fetchNewestModel();
        if ($model) {
            Cache::put(self::CACHE_KEY, $model, self::CACHE_TTL);
            return $model;
        }

        // Modellliste nicht erreichbar → nicht cachen, Fallback verwenden
        return config('services.anthropic.fallback_model', 'claude-sonnet-5-5');
    }

    /**
     * Alle Modelle, die die API aktuell anbietet.
     */
    public function availableModels(): array
    {
        if (!$this->hasApiKey()) {
            return [];
        }

        $response = $this->http(15)->get(self::API_URL . '/models', ['limit' => 100]);

        if (!$response->successful()) {
            Log::warning('Claude: Modellliste nicht abrufbar', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            return [];
        }

        return $response->json('data') ?? [];
    }

    private function fetchNewestModel(): ?string
    {
        try {
            $family = strtolower((string) config('services.anthropic.model_family', 'sonnet'));

            $newest = collect($this->availableModels())
                ->filter(fn ($m) => str_contains(strtolower($m['id'] ?? ''), $family))
                ->sortByDesc(fn ($m) => $m['created_at'] ?? '')
                ->first();

            $id = is_array($newest) ? ($newest['id'] ?? null) : null;

            if ($id) {
                Log::info('Claude: Modell automatisch gewählt', ['model' => $id]);
            } else {
                Log::warning('Claude: kein passendes Modell gefunden', ['familie' => $family]);
            }

            return $id;
        } catch (\Throwable $e) {
            Log::warning('Claude: Modellwahl fehlgeschlagen', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Anfrage an /v1/messages. Gibt die komplette JSON-Antwort zurück.
     *
     * @throws RuntimeException bei API-Fehlern
     */
    public function messages(array $messages, int $maxTokens = 1024, int $timeout = 60, array $extra = []): array
    {
        if (!$this->hasApiKey()) {
            throw new RuntimeException('API-Key nicht konfiguriert');
        }

        $model    = $this->model();
        $response = $this->send($model, $messages, $maxTokens, $timeout, $extra);

        // Modell abgeschaltet/unbekannt → neu wählen und einmal wiederholen
        if ($response->status() === 404) {
            Log::warning('Claude: Modell nicht gefunden, wähle automatisch neu', [
                'model' => $model,
                'body'  => $response->body(),
            ]);

            $newModel = $this->autoModel(true);

            if ($newModel !== $model) {
                if (!empty(config('services.anthropic.model'))) {
                    Log::warning('Claude: ANTHROPIC_MODEL in .env ist veraltet – bitte entfernen', [
                        'alt' => $model,
                        'neu' => $newModel,
                    ]);
                }
                $response = $this->send($newModel, $messages, $maxTokens, $timeout, $extra);
            }
        }

        if (!$response->successful()) {
            Log::error('Anthropic API Error', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            $msg = $response->json('error.message') ?? '';
            throw new RuntimeException('API-Fehler: ' . $response->status() . ($msg ? ' – ' . $msg : ''));
        }

        return $response->json() ?? [];
    }

    /**
     * Einfacher Text-Prompt → Antworttext.
     */
    public function text(string $prompt, int $maxTokens = 1024, int $timeout = 60): string
    {
        return $this->extractText($this->messages([
            ['role' => 'user', 'content' => $prompt],
        ], $maxTokens, $timeout));
    }

    /**
     * Bild (Base64) + Prompt → Antworttext.
     */
    public function vision(string $base64Image, string $prompt, int $maxTokens = 800, int $timeout = 60): string
    {
        return $this->extractText($this->messages([
            [
                'role'    => 'user',
                'content' => [
                    [
                        'type'   => 'image',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => self::detectMediaType($base64Image),
                            'data'       => $base64Image,
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => $prompt,
                    ],
                ],
            ],
        ], $maxTokens, $timeout));
    }

    /**
     * Media-Type aus Base64-Daten erkennen.
     */
    public static function detectMediaType(string $base64): string
    {
        return match (true) {
            str_starts_with($base64, 'iVBOR') => 'image/png',
            str_starts_with($base64, 'R0lG')  => 'image/gif',
            str_starts_with($base64, 'UklG')  => 'image/webp',
            default                           => 'image/jpeg',
        };
    }

    /**
     * Alle Text-Blöcke der Antwort zusammenfügen.
     */
    public function extractText(array $response): string
    {
        return collect($response['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');
    }

    private function send(string $model, array $messages, int $maxTokens, int $timeout, array $extra): Response
    {
        return $this->http($timeout)->post(self::API_URL . '/messages', array_merge([
            'model'      => $model,
            'max_tokens' => $maxTokens,
            'messages'   => $messages,
        ], $extra));
    }

    private function http(int $timeout): PendingRequest
    {
        return Http::withHeaders([
            'x-api-key'         => $this->apiKey,
            'anthropic-version' => self::API_VERSION,
            'Content-Type'      => 'application/json',
        ])->timeout($timeout);
    }
}
