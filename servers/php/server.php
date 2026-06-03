<?php

header('Content-Type: application/json');

$delay = isset($_GET['delay']) ? (float)$_GET['delay'] : 0;

if ($delay > 0) {
    // Interpret delay as milliseconds and convert to microseconds for usleep
    usleep((int)($delay * 1000));
}

echo json_encode([
    'time' => microtime(true),
    'id' => uniqid('req_', true),
    'delay_requested' => $delay
]);
