<?php
return function (\PDO $pdo): void {
    \ITOMS\BaseSeeder::syncPermissions($pdo, ['problems.view', 'problems.manage', 'changes.view', 'changes.create', 'changes.approve', 'changes.manage', 'catalogue.view', 'catalogue.manage', 'onboarding.view', 'onboarding.manage']);
    // Sample content, clearly flagged, only on a database that has none yet. Editable and removable like any other record.
    if ((int)$pdo->query('SELECT COUNT(*) FROM catalogue_items')->fetchColumn() === 0) {
        $cat = (int)$pdo->query("SELECT id FROM ticket_categories ORDER BY (name LIKE '%Software%') DESC, id LIMIT 1")->fetchColumn();
        if ($cat) {
            $ins = $pdo->prepare('INSERT INTO catalogue_items (name,grp,description,prompts,expected_days,ticket_category_id,priority,is_sample,sort_order) VALUES (?,?,?,?,?,?,?,1,?)');
            $rows = [
                ['Install or update software', 'Software', 'Ask for an application to be installed or updated on your computer.', "Which application and version?\nWhy do you need it?\nWhich computer (asset tag or name)?", 3, 'medium', 10],
                ['Access to a shared folder or system', 'Access', 'Ask for access to a folder, application or system you do not have yet.', "Which folder or system?\nWho approved this (name)?\nHow long do you need it?", 2, 'medium', 20],
                ['Reset my password or unlock my account', 'Access', 'You are locked out or have forgotten a password.', "Which account or system?\nWhen did it last work?", 1, 'high', 30],
                ['Request a laptop or equipment', 'Equipment', 'Ask for new or replacement equipment. For a short loan use Equipment loans instead.', "What do you need?\nWhy (new starter, broken, upgrade)?\nWhen do you need it by?", 5, 'medium', 40],
                ['Report a problem with a meeting room or printer', 'Facilities', 'Something shared is not working.', "Which room or printer?\nWhat happens?", 2, 'medium', 50],
            ];
            foreach ($rows as [$n, $g, $d, $p, $days, $pri, $o]) { $ins->execute([$n, $g, $d, $p, $days, $cat, $pri, $o]); }
        }
    }
    if ((int)$pdo->query('SELECT COUNT(*) FROM checklist_templates')->fetchColumn() === 0) {
        $t = $pdo->prepare('INSERT INTO checklist_templates (kind,name,is_sample) VALUES (?,?,1)'); $i = $pdo->prepare('INSERT INTO checklist_template_items (template_id,title,sort_order) VALUES (?,?,?)');
        $sets = [
            ['onboarding', 'New starter (sample)', ['Create the user account and set a temporary password', 'Assign the correct role and department', 'Prepare and assign a computer', 'Set up email and shared folders', 'Give access to the systems their job needs', 'Explain the password and security rules', 'Show them the Knowledge base and Learning hub', 'Confirm with their manager that everything works']],
            ['offboarding', 'Leaver (sample)', ['Confirm the last working day with HR or the manager', 'Collect or record return of all equipment', 'Reassign or return software licences', 'Remove access to shared folders and systems', 'Back up or hand over their files to the manager', 'Disable the user account', 'Record anything that needs follow-up']],
        ];
        foreach ($sets as [$k, $n, $items]) { $t->execute([$k, $n]); $tid = (int)$pdo->lastInsertId(); foreach ($items as $o => $title) { $i->execute([$tid, $title, ($o + 1) * 10]); } }
    }
};
