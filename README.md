# lbcdev/laravel-slot-booking

🚧 **Pre-1.0** · PHP ^8.2 · Laravel 12 y 13 (13 requiere PHP ≥8.3) · MIT

Capa de reservas Eloquent de la suite de horarios de LBCDev. Sirve para alquilar pistas deportivas como las del Ayuntamiento de Almonte, reservar salas o repartir plazas por franjas. Una pista abierta de lunes a viernes de 09:00 a 14:00 ofrece cinco turnos de una hora o diez de media hora al día.

`lbcdev/schedule-core` interpreta el horario y sus excepciones, y genera los turnos con `SlotGenerator`. Este paquete descuenta la ocupación y guarda las reservas. Si el recurso ya usa `lbcdev/laravel-opening-hours`, basta con devolver `$this->schedule()` en `bookingSchedule()`. Esa integración es opcional.

## Instalación

Cuando esté publicado, ejecuta en tu aplicación

```bash
composer require lbcdev/laravel-slot-booking
php artisan migrate
```

Si el núcleo aún no está en Packagist, registra el repositorio VCS `https://github.com/LBCDev-Libs/schedule-core` en el Composer de la aplicación. Composer solo consulta los repositorios del proyecto raíz.

Laravel descubre el proveedor y carga la migración automáticamente. Para personalizar la instalación antes de migrar, publica los archivos que necesites.

```bash
php artisan vendor:publish --tag=slot-booking-config
php artisan vendor:publish --tag=slot-booking-translations
```

En `config/slot-booking.php`, ajusta `table_names.bookings` si la tabla ya existe. Comprueba que las claves de los modelos son compatibles con `morphs` y `nullableMorphs`. Para adaptar la migración, pon `load_migrations` en `false` y ejecuta

```bash
php artisan vendor:publish --tag=slot-booking-migrations
php artisan migrate
```

## Una pista de Almonte

En el modelo de una pista existente, define el horario local. Los días omitidos quedan cerrados.

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use LBCDev\SlotBooking\Concerns\IsBookable;
use LBCDev\SlotBooking\Contracts\Bookable;

class Court extends Model implements Bookable
{
    use IsBookable;

    public function bookingSchedule(): Schedule
    {
        $day = DaySchedule::custom(['09:00-14:00']);

        return new Schedule(
            new WeeklySchedule(array_fill(1, 5, $day)),
            timezone: 'Europe/Madrid',
        );
    }

    public function bookingMinNoticeMinutes(): int
    {
        return 30;
    }

    public function bookingMaxAdvanceDays(): ?int
    {
        return 14;
    }
}
```

Inyecta el singleton `SlotBooking` o resuélvelo con `app()`. Este ejemplo elige el primer turno libre del próximo lunes y reserva la pista para el usuario autenticado. La aplicación decide quién tiene permiso para reservar.

```php
use App\Models\Court;
use LBCDev\SlotBooking\Exceptions\SlotNotAvailableException;
use LBCDev\SlotBooking\SlotBooking;

$service = app(SlotBooking::class);
$court = Court::findOrFail(1);
$monday = now('Europe/Madrid')->next('Monday');
$slots = $service->availableSlots($court, $monday);
$free = $slots->first(fn ($item) => $item->isAvailable());

if ($free === null) {
    return response()->json(['message' => 'Sin plazas'], 409);
}

try {
    $booking = $service->book(
        $court,
        $free->slot->start,
        auth()->user(),
        quantity: 1,
        attrs: ['notes' => 'Dobles', 'meta' => ['players' => 4]],
    );
} catch (SlotNotAvailableException $error) {
    return response()->json(['code' => $error->getErrorCode(), 'message' => $error->getMessage()], 409);
}

return response()->json(['reference' => $booking->reference], 201);
```

## Contrato y disponibilidad

El recurso debe ser un modelo Eloquent guardado. `IsBookable` añade `bookings()` y consulta primero los atributos del modelo y después `slot-booking.defaults`. Puedes sobrescribir cada método.

| Método de Bookable | Atributo | Valor predeterminado |
| --- | --- | --- |
| `bookingSchedule(): Schedule` | — | Lo implementa el recurso |
| `slotDurationMinutes(): int` | `slot_duration_minutes` | 60 |
| `slotStepMinutes(): int` | `slot_step_minutes` | Duración |
| `slotCapacity(): int` | `slot_capacity` | 1 |
| `bookingMinNoticeMinutes(): int` | `booking_min_notice_minutes` | 0 |
| `bookingMaxAdvanceDays(): ?int` | `booking_max_advance_days` | null, sin límite |

La zona del `Schedule` determina el día local. Para usar la configuración al construirlo, pasa `timezone: $this->bookingTimezone()`. El trait usa `slot-booking.timezone` y, si vale `null`, `app.timezone`. Los campos `starts_at`, `ends_at` y `cancelled_at` se guardan en UTC.

`availableSlotsForRange($court, $desde, $hasta)` incluye ambos extremos y devuelve una colección por fecha `Y-m-d`, vacía en días cerrados o fuera de plazo. Ambos métodos de consulta aceptan fechas locales `Y-m-d` o instantes `DateTimeInterface` y un reloj opcional como último argumento. Los límites son inclusivos. Con cero días de margen máximo solo se admite hoy. Se excluyen los inicios pasados incluso con antelación cero.

Cada `AvailableSlot` expone `slot`, `capacity`, `booked`, `remaining` e `isAvailable()`. También se devuelven los turnos llenos. Se suman todas las cantidades activas que solapan el intervalo, aunque solo cubran una parte. Una reserva que termina a las 10:00 deja libre el turno de las 10:00. El mismo criterio se aplica en `$court->bookings()->active()->between($inicio, $fin)`.

## Reservas y estados

`book()` exige el instante exacto de inicio y solo acepta `notes` y `meta` en `attrs`. Usa un array para `meta`. La cantidad debe estar entre 1 y las plazas restantes, con un máximo portable de 32 767 por reserva por el tipo SMALLINT de PostgreSQL. El índice único protege la referencia aleatoria de `reference_length` caracteres (10 por defecto). Tras tres colisiones puede propagarse el error de base de datos.

`SlotNotAvailableException::getErrorCode()` devuelve `slot_not_found` para inicios fuera de la cuadrícula o días cerrados, `slot_full` si no quedan plazas, `quantity_exceeded` para cantidades inválidas, `too_soon` por falta de antelación y `too_far` si se supera el horizonte. Hay mensajes en español e inglés bajo `slot-booking::errors`.

- `initial_status` admite `confirmed` (por defecto) o `pending`. Ambos ocupan plazas.
- `confirm($booking)` confirma una pendiente. `cancel($booking, 'Lluvia')` cancela una pendiente o confirmada y guarda el motivo en `meta.cancellation_reason`.
- `markNoShow($booking)` y `complete($booking)` solo admiten reservas confirmadas. La aplicación decide cuándo llamarlos.
- `cancelled`, `no_show` y `completed` son finales y liberan capacidad. Una transición inválida lanza `InvalidBookingTransitionException`.

Laravel despacha `BookingCreated` y `BookingCancelled` tras confirmar la transacción. Ambos exponen `$booking` y la cancelación incluye `$reason`. Añade el trait `LBCDev\SlotBooking\Concerns\HasBookings` al usuario para consultar `bookingsMade()`. Para crear datos de prueba usa `Booking::factory()->for($court, 'bookable')->create()` con `LBCDev\SlotBooking\Models\Booking`.

## Transacciones y concurrencia

La disponibilidad es una consulta informativa. Al reservar, el servicio vuelve a cargar el recurso desde la base de datos y comprueba el horario y la ocupación dentro de la transacción. Guarda antes cualquier cambio en la pista. Usa la misma conexión para el recurso y sus reservas.

- **MySQL con InnoDB** bloquea la fila del recurso con `FOR UPDATE` y lee las reservas solapadas con bloqueo. Las llamadas para una misma pista se serializan incluso si todavía no hay reservas. Los bloqueos de rango pueden afectar a otras escrituras.
- **PostgreSQL** con `READ COMMITTED` espera por la fila del recurso y la siguiente consulta ve las reservas ya confirmadas en la base de datos. Con `REPEATABLE READ` una instantánea anterior puede ocultar altas recientes. Usa `READ COMMITTED` o gestiona los reintentos de toda la transacción en `SERIALIZABLE`.
- **SQLite** admite un escritor a la vez. Un `UPDATE` sin filas coincidentes solicita el bloqueo de escritura antes de leer el recurso. Bajo contención puede fallar con `SQLITE_BUSY` o `SQLITE_LOCKED`. Dos bases `:memory:` independientes no comparten reservas.

Los cambios de estado bloquean la reserva y vuelven a validar su estado. Las escrituras directas, las factories y las modificaciones independientes de horarios no siguen necesariamente este protocolo. Coordina esos cambios con el bloqueo del recurso. Laravel puede reintentar algunos conflictos hasta tres intentos. Un fallo de bloqueo puede llegar a la aplicación como excepción de base de datos.

## Desarrollo

Instala las dependencias con `composer install`. Ejecuta `vendor/bin/phpunit` y `vendor/bin/pint --test`. La matriz usa Testbench 9, 10 y 11 para Laravel 12 y 13. Composer permite PHPUnit 11.5 en PHP 8.2 y PHPUnit 12 en combinaciones compatibles. Las pruebas usan SQLite en memoria. Para comprobar concurrencia en producción, prueba dos conexiones a una misma base de datos disputando la última plaza.
