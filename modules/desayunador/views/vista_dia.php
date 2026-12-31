<?php if (!$turnos): ?>
<p class="text-muted fst-italic mb-0">Este sábado todavía no tiene equipo.</p>
<?php else: ?>
<?php foreach ($turnos as $t) { require __DIR__ . '/_turno.php'; } ?>
<?php endif; ?>
