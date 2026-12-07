<?php

// Parámetros del proceso de solicitudes y de sus dos reacciones (consumidores del evento SolicitudCreada).
return [
    // Destinatario ficticio de la notificación simulada: el responsable del Nodo L5
    'responsable' => env('SOLICITUDES_RESPONSABLE', 'responsable.l5@tienda.test'),

    // Una cola por consumidor: cada reacción la procesa su propio proceso queue:work
    'cola_auditoria' => env('COLA_AUDITORIA', 'auditoria'),
    'cola_notificaciones' => env('COLA_NOTIFICACIONES', 'notificaciones'),

    // Permite el campo "simular_fallo" para demostrar que, si la transacción falla, el evento no se emite.
    // Solo debe activarse en el entorno local de la práctica.
    'permitir_fallo_simulado' => (bool) env('SOLICITUDES_FALLO_SIMULADO', false),
];
