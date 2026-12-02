<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\ExchangeRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SunatExchangeRateService
{
    public function fetchLiveProposal(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget('luxstay_sunat_rates');
        }

        $external = Cache::remember('luxstay_sunat_rates', now()->addMinutes(15), function () {
            // 1. Fuente Primaria: SUNAT Oficial vía apis.net.pe
            try {
                $response = Http::withHeaders([
                    'Accept'     => 'application/json',
                    'User-Agent' => 'LuxStayPMS/2.0 (Laravel 13)',
                ])->timeout(8)->get('https://api.apis.net.pe/v1/tipo-cambio-sunat');

                if ($response->successful() && isset($response['compra'], $response['venta'])) {
                    return [
                        'connected' => true,
                        'provider'  => 'SUNAT Oficial (api.apis.net.pe)',
                        'usd_buy'   => (float) $response['compra'],
                        'usd_sell'  => (float) $response['venta'],
                        'date'      => $response['fecha'] ?? now()->timezone('America/Lima')->toDateString(),
                    ];
                }
            } catch (\Throwable $e) {
                // Continúa a fuente secundaria
            }

            // 2. Fuente Secundaria de Respaldo en Vivo: ExchangeRate-API (PEN)
            try {
                $fallback = Http::timeout(8)->get('https://open.er-api.com/v6/latest/USD');
                if ($fallback->successful() && isset($fallback['rates']['PEN'])) {
                    $midRate = (float) $fallback['rates']['PEN'];
                    return [
                        'connected' => true,
                        'provider'  => 'Referencia Cambiaria Internacional (PEN/USD)',
                        'usd_buy'   => round($midRate - 0.015, 4),
                        'usd_sell'  => round($midRate + 0.015, 4),
                        'date'      => now()->timezone('America/Lima')->toDateString(),
                    ];
                }
            } catch (\Throwable $e) {
                // Continúa a respaldo local
            }

            return null;
        });

        if ($external === null) {
            Cache::forget('luxstay_sunat_rates');
            $sunatUsdBuy  = 3.4680;
            $sunatUsdSell = 3.4760;
            $sunatDate    = now()->timezone('America/Lima')->toDateString();
            $providerName = 'Respaldo Local (Sin conexión externa)';
            $apiConnected = false;
        } else {
            $sunatUsdBuy  = $external['usd_buy'];
            $sunatUsdSell = $external['usd_sell'];
            $sunatDate    = $external['date'];
            $providerName = $external['provider'];
            $apiConnected = $external['connected'];
        }

        // Regla comercial favorable al hotel: compra más barata (-0.05), venta más cara (+0.08)
        $proposedUsdBuy  = round($sunatUsdBuy - 0.05, 4);
        $proposedUsdSell = round($sunatUsdSell + 0.08, 4);

        // Euro referenciado sobre cotización SUNAT con margen comercial del hotel
        $sunatEurBuy     = round($sunatUsdBuy * 1.082, 4);
        $sunatEurSell    = round($sunatUsdSell * 1.088, 4);
        $proposedEurBuy  = round($sunatEurBuy - 0.06, 4);
        $proposedEurSell = round($sunatEurSell + 0.10, 4);

        $currentUsd = ExchangeRate::where('currency', 'USD')->where('status', 'approved')->latest('id')->first();
        $currentEur = ExchangeRate::where('currency', 'EUR')->where('status', 'approved')->latest('id')->first();

        return [
            'api_connected' => $apiConnected,
            'provider_name' => $providerName,
            'sunat_date'    => $sunatDate,
            'fetched_at'    => now()->timezone('America/Lima')->format('d/m/Y H:i:s'),
            'schedule_info' => Cache::get('luxstay_last_scheduled_sync', [
                'slot'        => 'En espera de ventana programada',
                'executed_at' => '06:00 AM y 12:00 PM (+3 checks c/15 min)',
            ]),
            'USD' => [
                'current_buy'   => (float) ($currentUsd->buy_rate ?? 3.7000),
                'current_sell'  => (float) ($currentUsd->sell_rate ?? 3.8200),
                'sunat_buy'     => $sunatUsdBuy,
                'sunat_sell'    => $sunatUsdSell,
                'proposed_buy'  => $proposedUsdBuy,
                'proposed_sell' => $proposedUsdSell,
                'has_diff'      => !$currentUsd || abs((float) $currentUsd->buy_rate - $proposedUsdBuy) >= 0.005,
            ],
            'EUR' => [
                'current_buy'   => (float) ($currentEur->buy_rate ?? 4.0000),
                'current_sell'  => (float) ($currentEur->sell_rate ?? 4.1800),
                'sunat_buy'     => $sunatEurBuy,
                'sunat_sell'    => $sunatEurSell,
                'proposed_buy'  => $proposedEurBuy,
                'proposed_sell' => $proposedEurSell,
                'has_diff'      => !$currentEur || abs((float) $currentEur->buy_rate - $proposedEurBuy) >= 0.005,
            ],
        ];
    }
}