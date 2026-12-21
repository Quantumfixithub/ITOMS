<?php
return function (\PDO $pdo): void { \ITOMS\BaseSeeder::syncPermissions($pdo, ['assets.import', 'assets.audit', 'assets.software']); };
