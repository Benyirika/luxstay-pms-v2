# LuxStay PMS v2 — Sistema multisucursal de gestión hotelera

Sistema de gestión hotelera (PMS) para una cadena con tres sedes en el Valle Sagrado: **Cusco, Písac y Ollantaytambo**. Cubre todo el ciclo de una estadía, desde la reserva en línea hasta el check-out y la limpieza de la habitación. Cada sede trabaja con sus propios datos y permisos.

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![PHPUnit](https://img.shields.io/badge/PHPUnit-86_tests-3C9CD7)
![Oracle Cloud](https://img.shields.io/badge/Oracle_Cloud-Ubuntu_24.04-C74634)

**🔗 Demo en vivo:** https://luxstay-demo.duckdns.org

---

## Funcionalidades

### Portal público
- **Reservas en línea** con un asistente de varios pasos. Valida la capacidad de la habitación y limita los servicios extra.
- **Registro e inicio de sesión de clientes**, con correo y DNI o con **Google OAuth** (Laravel Socialite).
- **Libro de Reclamaciones virtual** según la normativa **INDECOPI**: datos completos del consumidor, apoderado obligatorio para menores de edad y plazo de respuesta de 15 días hábiles.

### Recepción
- Confirmación de prerreservas web y registro de huéspedes que llegan sin reserva, con escaneo del documento de identidad.
- **Check-in / check-out**, cambio de habitación, servicios extra y pagos en **PEN, USD y EUR** con hasta tres pagadores.
- Cancelaciones con penalidad escalonada y transiciones de estado controladas.
- Registro de daños con **acta firmada digitalmente** y **ficha policial en PDF**.

### Housekeeping (PWA móvil)
- App instalable en el celular que muestra solo las habitaciones de la sede del trabajador.
- Marcado de habitaciones limpias, reportes de mantenimiento que bloquean la habitación hasta resolverse y gestión de objetos perdidos.
- Sincronización **en tiempo real** con recepción mediante WebSockets (Laravel Reverb + Echo).

### Administración
- Dashboard de analítica por sede y global (día, semana, mes) con ApexCharts.
- Gestión de usuarios y roles: crear, suspender y asignar sede.
- **Tipo de cambio SUNAT** sincronizado automáticamente (comando programado con verificaciones a las 06:00 y 12:00). Las tasas pasan por un flujo de aprobación auditado.
- Catálogo de servicios extra con límites configurables.

## Seguridad

- **RBAC** con `spatie/laravel-permission`, con 4 roles: admin, recepción, housekeeping y cliente.
- **Aislamiento por sede**: un usuario no puede operar reservas ni habitaciones de otra sucursal.
- Protección CSRF, **rate limiting** contra fuerza bruta (HTTP 429), cabeceras `no-store` en paneles internos y sesión invalidada al cerrar sesión.
- Paneles de admin y recepción bloqueados en dispositivos móviles. Solo housekeeping opera desde el celular.
- **Bitácora de auditoría** con `spatie/laravel-activitylog`.

## Pruebas automatizadas

**86 pruebas de feature e integración con PHPUnit 12.** Cubren reservas públicas, recepción, housekeeping, administración, el libro de reclamaciones, la autenticación y la seguridad.

```bash
php artisan test
```

| Suite | Qué valida |
|---|---|
| `PublicBookingTest` | Asistente de reservas, registro de clientes, Google OAuth, límites de capacidad |
| `ReceptionOperationsTest` | Ciclo completo de estadía, pagos multimoneda, penalidades, transiciones de estado |
| `HousekeepingOperationsTest` | PWA por sede, limpieza, mantenimiento, objetos perdidos |
| `AdminPanelTest` | Métricas, usuarios, aprobación de tipos de cambio, servicios extra |
| `ComplaintsBookTest` | Campos INDECOPI, menores con apoderado, respuesta oficial |
| `LuxStaySecurityTest` / `StaffAuthenticationTest` | CSRF, fuerza bruta, RBAC, bloqueo móvil, sesiones |

## Stack técnico

| Capa | Tecnologías |
|---|---|
| Backend | PHP 8.3, Laravel 13, Eloquent ORM, Laravel Reverb, Socialite, colas en base de datos |
| Frontend | Blade, Alpine.js, Tailwind CSS 4, DaisyUI 5, Vite 8, ApexCharts, SweetAlert2, FilePond |
| PWA | vite-plugin-pwa, Workbox |
| Base de datos | MySQL (producción y pruebas), SQLite (desarrollo) |
| Paquetes | spatie/laravel-permission, spatie/laravel-activitylog, barryvdh/laravel-dompdf, simple-qrcode, intervention/image |
| Despliegue | Oracle Cloud (Ubuntu 24.04, Caddy, PHP-FPM 8.3 y MySQL); Dockerfile compatible con Railway |

## Arquitectura

El código está organizado **por dominios**, con la lógica de negocio separada de los controladores:

```
app/
├── Domain/
│   ├── Finance/        # Tipos de cambio SUNAT, pagos
│   ├── Hotel/          # Sedes, habitaciones, tipos, servicios extra
│   ├── Incidents/      # Daños, mantenimiento, objetos perdidos
│   └── Reservations/   # Reservas, huéspedes, estados
├── Http/Controllers/   # Admin, Recepción, Housekeeping/Público, Auth
├── Events/             # HotelOperationsUpdated (broadcast en tiempo real)
└── Console/Commands/   # luxstay:sync-rates (SUNAT)
```

## Instalación local

Requisitos: PHP 8.3, Composer, Node 20 y MySQL (por ejemplo, con Laragon).

```bash
git clone https://github.com/Benyirika/luxstay-pms-v2.git
cd luxstay-pms-v2
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev
```

Para ejecutar las pruebas, crea antes la base de datos `luxstay_v2_test` en MySQL.

## Autor

**Daniel Prado Farfán**, estudiante de Ingeniería de Sistemas e Informática en la Universidad Continental (Cusco, Perú).
GitHub: [@Benyirika](https://github.com/Benyirika)
