<?php

namespace App\Console\Commands;

use App\Domain\Finance\Services\SunatExchangeRateService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncSunatRatesCommand extends Command
{
    protected $signature = 'luxstay:sync-rates {--slot=scheduled : Ventana horaria ejecutada}';
    protected $description = 'Consulta oficial USD/EUR en SUNAT y verifica cambios de última hora';

    public function handle(SunatExchangeRateService $sunatService): int
    {
        $slot = (string) $this->option('slot');
        $proposal = $sunatService->fetchLiveProposal(forceRefresh: true);

        Cache::put('luxstay_last_scheduled_sync', [
            'slot'          => $slot,
            'executed_at'   => now()->timezone('America/Lima')->format('d/m/Y H:i:s'),
            'api_connected' => $proposal['api_connected'],
            'usd_diff'      => $proposal['USD']['has_diff'],
            'eur_diff'      => $proposal['EUR']['has_diff'],
        ], now()->addHours(24));

        $this->info("[{$slot}] Sincronización SUNAT ejecutada a las " . now()->timezone('America/Lima')->format('H:i:s'));

        return self::SUCCESS;
    }
}