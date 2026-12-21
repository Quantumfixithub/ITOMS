<?php
return function (\PDO $pdo): void { \ITOMS\BaseSeeder::syncPermissions($pdo, ["assistant.use"]); };
