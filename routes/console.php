<?php

use Illuminate\Support\Facades\Schedule;

// Ventana 1 (Apertura SUNAT 06:00 AM + 3 verificaciones de seguridad cada 15 min)
Schedule::command('luxstay:sync-rates --slot="06:00 Apertura SUNAT"')
    ->timezone('America/Lima')
    ->dailyAt('06:00');

Schedule::command('luxstay:sync-rates --slot="06:15 Verificación 1/3"')
    ->timezone('America/Lima')
    ->dailyAt('06:15');

Schedule::command('luxstay:sync-rates --slot="06:30 Verificación 2/3"')
    ->timezone('America/Lima')
    ->dailyAt('06:30');

Schedule::command('luxstay:sync-rates --slot="06:45 Verificación 3/3"')
    ->timezone('America/Lima')
    ->dailyAt('06:45');

// Ventana 2 (Medio día 12:00 PM + 3 verificaciones de seguridad cada 15 min)
Schedule::command('luxstay:sync-rates --slot="12:00 Medio Día SUNAT"')
    ->timezone('America/Lima')
    ->dailyAt('12:00');

Schedule::command('luxstay:sync-rates --slot="12:15 Verificación 1/3"')
    ->timezone('America/Lima')
    ->dailyAt('12:15');

Schedule::command('luxstay:sync-rates --slot="12:30 Verificación 2/3"')
    ->timezone('America/Lima')
    ->dailyAt('12:30');

Schedule::command('luxstay:sync-rates --slot="12:45 Verificación 3/3"')
    ->timezone('America/Lima')
    ->dailyAt('12:45');