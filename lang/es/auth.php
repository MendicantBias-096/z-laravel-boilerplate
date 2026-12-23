<?php

declare(strict_types=1);

/*
 * Laravel y Fortify piden estas líneas como `auth.*`, sin el prefijo del
 * módulo. Sin este archivo la pantalla enseña la clave: «auth.failed».
 */
return require app_path('Modules/Access/Resources/lang/es/auth.php');
