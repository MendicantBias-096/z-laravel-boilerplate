<?php

declare(strict_types=1);

/**
 * Lo que apunta a una tabla de Access sin una llave foránea que lo diga (R59).
 *
 * El rastro no detiene que se borre aquello de lo que habla, pero sí a su autor.
 */
return [
    'users' => ['audits.user_id'],
];
