<?php

return [
    'initial_status' => 'confirmed',
    'reference_length' => 10,
    'table_names' => ['bookings' => 'bookings'],
    'load_migrations' => true,
    'timezone' => null,
    'defaults' => [
        'slot_duration_minutes' => 60,
        'slot_step_minutes' => null,
        'slot_capacity' => 1,
        'booking_min_notice_minutes' => 0,
        'booking_max_advance_days' => null,
    ],
];
