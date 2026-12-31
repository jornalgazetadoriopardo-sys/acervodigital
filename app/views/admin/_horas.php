<?php /** Aberturas por hora do dia. Espera $horas (0..23 => total). */
$maxHora = max(1, max($horas)); $pico = array_sum($horas) ? array_search(max($horas), $horas) : null; ?>
<div class="colunas colunas--horas" role="img" aria-label="Aberturas por hora do dia.<?= $pico !== null ? ' Horário mais comum: ' . $pico . ' horas.' : '' ?>">
  <?php foreach ($horas as $h => $n): ?>
    <span class="colunas__item" title="<?= $h ?>h: <?= $n ?>"><i style="height: <?= round($n / $maxHora * 100) ?>%"></i></span>
  <?php endforeach; ?>
</div>
<p class="colunas__eixo"><span>0h</span><span>6h</span><span>12h</span><span>18h</span><span>23h</span></p>
<?php if ($pico !== null): ?><p class="apoio">Horário mais comum: entre <?= $pico ?>h e <?= ($pico + 1) % 24 ?>h.</p><?php endif; ?>
