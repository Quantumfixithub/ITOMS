<?php $title = 'Label ' . $a['asset_tag']; ?>
<div style="text-align:center;max-width:320px;margin:auto;border:2px solid #000;padding:16px;border-radius:10px"><div id="qr" data-text="<?= e($a['asset_tag']) ?>" style="display:flex;justify-content:center"></div><h2 style="margin:.6rem 0 0"><?= e($a['asset_tag']) ?></h2><div><?= e($a['name']) ?></div><small><?= e($a['serial_number']) ?></small></div>
<p style="text-align:center" class="noprint"><button class="btn" data-print>Print label</button></p>
<script src="<?= e(asset('js/qrcode.js')) ?>"></script><script src="<?= e(asset('js/label.js')) ?>"></script>
