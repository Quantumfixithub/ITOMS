<?php
return function (\PDO $pdo): void {
    \ITOMS\BaseSeeder::syncPermissions($pdo, ['workflows.view', 'workflows.manage']);
    $pdo->prepare('INSERT IGNORE INTO settings (`key`,`value`) VALUES ("workflow_cron_key", ?)')->execute([bin2hex(random_bytes(20))]);
    $pdo->exec('INSERT IGNORE INTO settings (`key`,`value`) VALUES ("workflow_last_tick", "0")');
};
