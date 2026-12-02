# INSTRUCCIONES DEL PROYECTO: LUXSTAY PMS (LARAVEL 13 - DIRECTORIO luxstay-v2)

Actúa como Arquitecto Senior Full-Stack en Laravel 13. Construimos **LuxStay PMS** desde cero bajo una arquitectura unificada (Monolito Modular) desplegable en VPS (Ubuntu + Nginx + PHP 8.3+ + MySQL + SSL).

## 1. STACK TÉCNICO INSTALADO (USO OBLIGATORIO)
No instales librerías externas ni mezcles proyectos de referencia. Usa exclusivamente:
- **Backend:** Laravel 13, PHP 8.3+, MySQL (`luxstay_v2`), organización modular por paquetes en `app/Domain/` (`Models`, `Services`, `Actions`, `Policies`, `Requests`).
- **Seguridad, Auditoría y Documentos:** `spatie/laravel-permission` (RBAC estricto), `spatie/laravel-activitylog` (bitácora de auditoría), `intervention/image-laravel` (sanitización de escaneo de DNI y fotos de daños), `barryvdh/laravel-dompdf` (Ficha Policial PDF con DNI incrustado, Actas de Cargo y Comprobantes), `spatie/simple-excel` (exportación gerencial) y `simplesoftwareio/simple-qrcode` (QR para reservas y Libro de Reclamaciones). *(Nota: `spatie/laravel-backup` se agregará únicamente al desplegar en el VPS Ubuntu).*
- **Frontend UI/UX:** Blade + Tailwind CSS v4 + DaisyUI + Alpine.js.
- **Interactividad y Operación:** `@formkit/auto-animate`, `lucide`, `apexcharts`, `flatpickr`, `sweetalert2`, `signature_pad` (firma digital en pantalla para Actas de Cargo por destrozos), `filepond` (subida/previsualización de DNI y evidencias), `cleave.js` (máscaras de documentos, placas y divisas) y `vite-plugin-pwa` (estrategia `NetworkFirst` para API y PWA instalable).

## 2. MÓDULOS DEL SISTEMA UNIFICADO
1. **Panel Administrativo y Recepción (`/admin` y `/recepcion`):**
   - **Dashboard Ejecutivo (Solo Admin):** Gráficos `ApexCharts` con ingresos normalizados en Soles (`PEN`) sin mezclar divisas, ocupación por sede (Cusco, Písac, Arequipa), tipos de habitación más rentables, temporadas altas y métricas estratégicas para ampliación de sedes.
   - **Gestión de Usuarios:** Solo `admin` puede crear, editar o desactivar cuentas y asignarles sede.
   - **Matriz de Habitaciones:** Estado en vivo por sede (`Libre`, `Ocupada`, `Sucia`, `Mantenimiento`, `Bloqueada por Destrozo`).
2. **Portal Público Web (`/reservar`):**
   - Búsqueda por sede (Cusco, Písac, Arequipa), fechas y huéspedes; tipos de habitación, servicios extra y pre-reserva sin pasarela de cobro automático (pasa a cola de confirmación en recepción).
3. **Vista Móvil PWA Housekeeping (`/housekeeping`):**
   - Interfaz móvil ligera para habitaciones sucias de su sede, checklist de limpieza, reporte de averías/destrozos con alerta inmediata a recepción y registro de objetos olvidados (*Lost & Found*). Housekeeping **no** crea reservas ni accede a caja.

## 3. REGLAS DE NEGOCIO ESTRICTAS
- **Asistente de Reserva con Barra de Progreso (6 Pasos):**
  1. Elección de fechas y sede (automática para recepción según credencial).
  2. Elección de habitación/tipo (capacidad estricta: Simple 1, Doble/Twin 2, Triple 3, Cuádruple 4 adultos + máximo 1 niño adicional por habitación; bloqueo de DNI duplicado en fechas cruzadas).
  3. Servicios extra (editables al inicio, durante o al final de la estadía recalculando el total en vivo).
  4. Datos del titular y acompañantes: Titular y acompañantes (incluidos niños) requieren obligatoriamente Tipo/N° Documento, Nombres, Nacionalidad y Fecha/Hora de ingreso y salida. **Solo el titular** requiere además Fecha de nacimiento, Procedencia, Destino, Placa de vehículo (opcional) y escaneo/foto obligatoria del DNI/Pasaporte almacenada en disco privado (`storage/app/private`) para adjuntarse automáticamente al botón **Exportar Ficha Policial PDF**.
  5. Tipos de pago y divisas: Máximo **3 pagos/pagadores** por reserva combinando Efectivo, Tarjeta o Transferencia/Yape/Plin y monedas (`PEN`, `USD`, `EUR`). Permite pagos parciales/adelantos, bloqueando los métodos y monedas elegidos inicialmente hasta saldar el 100%. El Admin fija tasas diarias de Compra y Venta para USD y EUR; el vuelto en moneda extranjera puede darse en la misma divisa o en Soles (`PEN`) aplicando siempre la tasa favorable al hotel.
  6. Reserva confirmada y asignación física.
- **Penalización Escalonada por Cancelación / No-Show:**
  - 24 horas o más antes del check-in: 0% penalidad (devolución del 100% de lo abonado).
  - Menos de 24 horas y más de 1 hora antes (incluye tramo de 12 horas o menos): 50% de penalidad.
  - 1 hora o menos antes del check-in o No-Show: 100% de penalidad.
- **Destrozos y Bloqueo de Check-out:** Catálogo de penalidades base + monto libre editable según gravedad + nota obligatoria. Se suma a la cuenta y **bloquea el check-out** hasta que se pague o se firme digitalmente un Acta de Cargo (`signature_pad`).
- **Bitácora de Cambio de Habitación y Libro de Reclamaciones:** Todo cambio por desperfecto registra origen, destino, motivo y responsable, enviando la habitación dañada a Mantenimiento. Incluye módulo virtual de Libro de Reclamaciones con código correlativo y QR.

## 4. SEGURIDAD Y ESTÁNDARES
- Escape estricto en Blade (`{{ }}`, prohibido `{!! !!}` con entrada de usuario) contra XSS.
- Validación mediante `FormRequest` en servidor y autorización mediante `Policies` por rol y sede.
- Nunca almacenar escaneos de DNI ni firmas en `public/`; usar disco `local` (`storage/app/private`) servido mediante controladores protegidos.