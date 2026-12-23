<?php

declare(strict_types=1);

return [

    /*
     * Va aquí y no en el `.env` porque no cambia de un entorno a otro: las
     * vistas escriben `x-ts-*`. Con la clave ausente ninguno existe, y pasado el
     * login no abre ninguna pantalla. El resto lo configura el paquete.
     */
    'prefix' => 'ts-',

];
