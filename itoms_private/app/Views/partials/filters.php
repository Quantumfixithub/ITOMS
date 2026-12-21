<?php /* usage: $filterFields = HTML of fields */ ?>
<form method="get" class="filters"><?= $filterFields ?><button class="btn">Filter</button><?php if ($_GET) { ?><a class="btn ghost" href="?">Clear</a><?php } ?></form>
