<?php
return function (\PDO $pdo): void { \ITOMS\BaseSeeder::syncPermissions($pdo, ["learning.view", "learning.create", "learning.edit", "learning.approve", "learning.manage"]); };
