<?php
// Runs after 0002_helpdesk.sql. Adds the new permissions to the roles that should have them by default.
return function (\PDO $pdo): void { \ITOMS\BaseSeeder::syncPermissions($pdo, ['tickets.claim', 'tickets.worklog', 'tickets.resolve', 'tickets.reopen', 'system.migrate']); };
