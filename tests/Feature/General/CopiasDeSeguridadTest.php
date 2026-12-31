<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Tests\TestCase;
use ZipArchive;

/**
 * Un backup configurado y un backup que funciona no son lo mismo, y el que
 * falla lo hace en silencio hasta el día que hace falta.
 *
 * Lo que estos casos cubren es la configuración, que es lo que se degrada solo
 * cuando alguien reactiva un aviso o cambia un destino sin mirar el otro, y el
 * empaquetado, con clave y sin ella.
 *
 * **Lo que no cubren, dicho para que nadie lo dé por hecho:** el dump de la
 * base. Se probó a mano y entero —`backup:run --only-db`, y el dump restaurado
 * en una base vacía devolvió los usuarios y los roles—, pero no está
 * automatizado: necesita que `pg_dump` pueda autenticarse, y eso cambia por
 * máquina (en DDEV hace falta `PGPASSWORD` porque el cliente de esa imagen
 * ignora `PGPASSFILE`).
 */
class CopiasDeSeguridadTest extends TestCase
{
    /**
     * Avisar de cada copia correcta enseña a ignorar el aviso, y entonces el
     * que importa —el de la copia que falló— llega a un buzón donde ya nadie
     * mira. Solo se notifica lo que exige actuar.
     */
    public function test_solo_se_notifica_lo_que_exige_actuar(): void
    {
        $notificaciones = config('backup.notifications.notifications');

        foreach ([
            BackupWasSuccessfulNotification::class,
            HealthyBackupWasFoundNotification::class,
            CleanupWasSuccessfulNotification::class,
        ] as $rutinaria) {
            $this->assertSame([], $notificaciones[$rutinaria] ?? null);
        }

        $this->assertNotEmpty(
            $notificaciones[BackupHasFailedNotification::class] ?? [],
            'Sin aviso de fallo nadie se entera de que hace semanas que no hay copia.',
        );
    }

    /**
     * `backup:monitor` es lo que distingue un backup que lleva semanas
     * fallando de uno que funciona, así que mira el mismo destino que escribe.
     */
    public function test_el_monitor_vigila_el_mismo_destino_que_se_escribe(): void
    {
        $this->assertSame(
            config('backup.backup.destination.disks'),
            config('backup.monitor_backups.0.disks'),
        );
    }

    /**
     * Un destinatario nulo no deja el aviso sin enviar: tira
     * `package:discover`, y con él `composer install`. Lo descubrió el CI, que
     * no tiene `.env`, y es exactamente lo que le pasaría a un proyecto hijo
     * recién clonado.
     */
    public function test_la_instalacion_no_depende_de_variables_de_entorno_de_correo(): void
    {
        // La clave presente y vacía es el caso que se escapó la primera vez:
        // `env('X', 'default')` devuelve `''`, no el default, y `''` tampoco es
        // un correo válido para spatie.
        putenv('BACKUP_NOTIFICATION_EMAIL=');
        putenv('MAIL_FROM_ADDRESS=');

        $destinatario = require config_path('backup.php');
        $destinatario = $destinatario['notifications']['mail']['to'];

        $this->assertIsString($destinatario);
        $this->assertNotSame('', $destinatario);
    }

    /**
     * `.env.example` trae la clave vacía, y `env()` la devuelve como `''`, no
     * como `null`. Hasta la 10.3.2, laravel-backup cifraba con esa clave vacía
     * y el respaldo fallaba con `ZipArchive::close(): Invalid argument`.
     */
    public function test_an_empty_password_leaves_the_backup_unencrypted(): void
    {
        $zip = $this->backUp(password: '');

        $this->assertStringEqualsFile(base_path('composer.json'), (string) $zip->getFromIndex(0));
    }

    public function test_a_password_encrypts_the_backup(): void
    {
        $zip = $this->backUp(password: 'secret');

        $this->assertFalse($zip->getFromIndex(0), 'El zip se abre sin la clave.');

        $zip->setPassword('secret');
        $this->assertStringEqualsFile(base_path('composer.json'), (string) $zip->getFromIndex(0));
    }

    /** Respalda de verdad un solo archivo y abre el zip que quedó en el disco. */
    private function backUp(string $password): ZipArchive
    {
        $disk = Storage::fake('local');

        config([
            'backup.backup.password' => $password,
            'backup.backup.source.files.include' => [base_path('composer.json')],
            'backup.backup.destination.disks' => ['local'],
        ]);

        $this->artisan('backup:run', ['--only-files' => true])->assertSuccessful();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($disk->path($disk->allFiles()[0])));

        return $zip;
    }
}
