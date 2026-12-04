<?php

declare(strict_types=1);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Error interno</title>
</head>
<body>
    <main>
        <h1><?= e((string) ($title ?? 'Error interno del servidor')) ?></h1>
        <p><?= e((string) ($message ?? 'No fue posible completar la solicitud.')) ?></p>
        <?php if (is_string($request_id ?? null) && $request_id !== ''): ?>
            <p>Referencia: <?= e($request_id) ?></p>
        <?php endif; ?>
        <?php if (is_array($debug_details ?? null) && $debug_details !== []): ?>
            <pre><?= e((string) json_encode($debug_details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
        <?php endif; ?>
    </main>
</body>
</html>
