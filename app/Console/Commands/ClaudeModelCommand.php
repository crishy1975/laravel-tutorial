<?php
// Pfad: app/Console/Commands/ClaudeModelCommand.php

namespace App\Console\Commands;

use App\Services\ClaudeService;
use Illuminate\Console\Command;

class ClaudeModelCommand extends Command
{
    protected $signature = 'claude:model
                            {--refresh : Modell sofort neu ermitteln}
                            {--list : Alle verfügbaren Modelle anzeigen}';

    protected $description = 'Zeigt das aktuell verwendete Claude-Modell';

    public function handle(ClaudeService $claude): int
    {
        if (!$claude->hasApiKey()) {
            $this->error('ANTHROPIC_API_KEY ist nicht gesetzt.');
            return self::FAILURE;
        }

        if ($this->option('list')) {
            $rows = collect($claude->availableModels())
                ->map(fn ($m) => [$m['id'] ?? '', $m['display_name'] ?? '', $m['created_at'] ?? ''])
                ->all();

            $this->table(['ID', 'Name', 'Erstellt'], $rows);
        }

        if ($this->option('refresh')) {
            $claude->autoModel(true);
        }

        $fixed = config('services.anthropic.model');
        $this->info('Verwendetes Modell: ' . $claude->model() . ($fixed ? ' (fest aus .env)' : ' (automatisch)'));

        return self::SUCCESS;
    }
}
