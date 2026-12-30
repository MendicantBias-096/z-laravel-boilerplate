<?php

declare(strict_types=1);

return [
    'someone' => 'Otra persona',
    'here' => ':name también la tiene abierta',
    'saved' => ':name acaba de guardar :fields.',
    'saved_by_me' => 'Acabas de guardar :fields en otra ventana.',
    'bring' => 'Ver lo nuevo',
    'brought' => 'Ya ves lo último',
    'brought_desc' => 'Lo que tú cambiaste sigue sin guardar.',
    'brought_clash' => 'También cambiaste :fields. Al guardar eliges cuál se queda.',

    'fields' => [
        'username' => 'el usuario',
        'email' => 'el correo',
        'first_name' => 'el nombre',
        'last_name' => 'el apellido',
        'is_active' => 'el estado',
        'role' => 'el rol',
        'extras' => 'los permisos adicionales',
        'display_name' => 'el nombre del rol',
        'permissions' => 'los permisos',
        'permission' => 'el permiso «:permission»',
    ],

    'values' => [
        'empty' => 'Vacío',
        'no_role' => 'Sin rol',
        'active' => 'Activo',
        'inactive' => 'Inactivo',
        'without' => 'No lo tiene',
        'no_expiry' => 'Sin vencimiento',
        'until' => 'Hasta el :date',
    ],

    'clash' => [
        'title' => ':name también cambió :field',
        'title_own' => 'Ya habías cambiado :field',
        'left' => ':name dejó',
        'you_left' => 'Guardaste',
        'you_wrote' => 'Tú pusiste',
        'unsaved' => 'sin guardar',
        'before' => 'Cuando abriste decía: :value',
        'remaining' => '{1} Después falta decidir otro cambio.|[2,*] Después faltan por decidir :count cambios.',
        'keep_editing' => 'Seguir editando',
        'take' => 'Dejar lo de :name',
        'take_saved' => 'Dejar lo guardado',
        'keep_mine' => 'Guardar lo mío',
        'stayed' => 'Se quedó lo que ya estaba',
        'stayed_desc' => 'No había nada más tuyo por guardar.',
    ],
];
