<?php
namespace ITOMS;
/**
 * Starter lessons for the Training centre. Loaded only when a Super Admin presses Load, always as drafts,
 * flagged is_sample. Wording is generic: read each lesson and adjust it to your own procedures before publishing.
 */
class LearningSampleService {
    const CATEGORIES = [['Getting started', 'Signing in and finding your way around ITOMS'], ['Helpdesk', 'Reporting and following IT problems'], ['Requests and equipment', 'Asking for services and borrowing equipment'],
        ['Troubleshooting', 'First checks you can do yourself'], ['Security', 'Keeping accounts and data safe'], ['Policies and onboarding', 'IT rules and joining or leaving the organisation']];
    /** [category, title, minutes, summary, steps[], faqs[], tags] */
    const LESSONS = [
        ['Getting started', 'ITOMS orientation', 5, 'What ITOMS is and what you can do in it.',
            ['Open the menu | The menu on the left lists the areas you may use. You only see what your role allows.', 'Find your dashboard | The first page shows your open tickets and equipment.', 'Look for notifications | The bell shows updates on your tickets and requests.', 'Know where to get help | Use the Knowledge base for self-help, and the Helpdesk when you need a person.'],
            ['I cannot see a menu item a colleague has. Why? | Menu items depend on your role. Ask IT if you think you need access.'], 'orientation,menu,start'],
        ['Getting started', 'Signing in and moving around', 4, 'How to sign in, sign out and use the menu on a phone or computer.',
            ['Open the ITOMS address | Use the link IT gave you. Bookmark it.', 'Sign in | Enter your work email and your password.', 'Use the menu | On a phone, tap the menu button at the top left.', 'Sign out when you finish | Always sign out on a shared computer.'],
            ['I forgot my password. What now? | Choose Forgot password on the sign-in page. If no email arrives, ask IT to set a new one.', 'Why was I signed out? | Sessions end after a period without activity, for your safety.'], 'login,password,menu'],
        ['Helpdesk', 'How to create a helpdesk ticket', 6, 'Report a problem so IT can fix it quickly.',
            ['Open Helpdesk | Choose Helpdesk in the menu, then New ticket.', 'Write a clear subject | Say what is wrong in one line, for example "Printer on floor 2 shows offline".', 'Describe the problem | Say what you were doing, what you expected, and what happened instead. Add any error message.', 'Choose a category and priority | Pick the closest category. Use high priority only when work has stopped.', 'Submit | You get a reference number. Keep it.'],
            ['How do I choose priority? | Choose by how much work is blocked, not by how annoyed you are. IT may change it.', 'Can I raise a ticket for a colleague? | Create it with their details in the description, and say it is on their behalf.'], 'ticket,incident,report'],
        ['Helpdesk', 'How to track a ticket', 4, 'See where your ticket stands and what IT has done.',
            ['Open Helpdesk | You see your own tickets.', 'Open a ticket | The status shows whether IT has started, is waiting for you, or has finished.', 'Read the updates | Replies from IT are shown in order.', 'Check notifications | You are told when the status changes.'],
            ['What does Pending mean? | IT is waiting for something, often an answer from you.', 'What if nothing happens? | Add a comment to the ticket. Do not open a duplicate.'], 'ticket,status,track'],
        ['Helpdesk', 'Talking to the technician on your ticket', 4, 'How to reply, add details and close the loop.',
            ['Open your ticket | Scroll to the comment box.', 'Answer questions fully | Give times, error messages and what you already tried.', 'Add a screenshot if it helps | Attach a PNG or JPG. Hide passwords before you attach it.', 'Tell IT when it works | If the fix worked, say so. Reopen the ticket if the problem returns.'],
            ['Can the technician see my private data? | Only what you put on the ticket. Never write your password in a comment.'], 'ticket,comment,communication'],
        ['Requests and equipment', 'Requesting an IT service', 5, 'Ask for standard services without writing a general ticket.',
            ['Open the Service catalogue | It lists the services IT offers.', 'Choose a service | Read what it includes and how long it usually takes.', 'Fill in the form | Answer each question. Some requests need approval.', 'Submit and follow it | A ticket is created. Follow it like any other ticket.'],
            ['What if my service is not listed? | Create a normal helpdesk ticket and describe what you need.'], 'catalogue,service,request'],
        ['Requests and equipment', 'Using the service catalogue', 4, 'Find the right service quickly.',
            ['Browse or search | Services are grouped. Use the search box for a keyword.', 'Check eligibility | Some services are for certain roles only.', 'Prepare what is asked | Have manager approval or details ready if the form asks for them.', 'Request it | Submit once. Duplicates slow everyone down.'],
            ['Who approves requests? | The form says. Your manager or the IT manager usually decides.'], 'catalogue,approval'],
        ['Requests and equipment', 'Borrowing equipment', 6, 'Reserve a projector, laptop or other item for a set time.',
            ['Open Loans | Choose Loans, then New loan request.', 'Pick the equipment and dates | The list shows only what is free for your dates.', 'Submit the request | An approver decides. You are notified.', 'Collect it | IT checks it out to you and records its condition.', 'Look after it | You are responsible for it until it is returned.'],
            ['Can I extend a loan? | Ask IT before the return date. Do not simply keep it.'], 'loan,equipment,borrow'],
        ['Requests and equipment', 'Returning equipment', 4, 'Hand equipment back correctly so the record closes.',
            ['Return it on time | Take it to the IT desk by the agreed date.', 'Return everything | Cables, bags and chargers count.', 'Report damage | Tell IT about any fault. Honest reports avoid disputes.', 'Check the record | The loan shows as returned once IT confirms.'],
            ['What if I lost something? | Tell IT straight away so it can be recorded and replaced.'], 'loan,return'],
        ['Getting started', 'Using the Knowledge base', 4, 'Find answers yourself before you raise a ticket.',
            ['Open Knowledge base | Choose it in the menu.', 'Search | Use two or three plain words, for example "wifi password".', 'Read the whole article | Follow the steps in order.', 'Say if it helped | Use the helpful buttons so IT can improve it.', 'Still stuck? | Raise a ticket and mention the article you tried.'],
            ['Why can I not see some articles? | Some are for IT staff only.'], 'knowledge,search,self-help'],
        ['Troubleshooting', 'Basic computer troubleshooting', 7, 'Checks to make before you call IT.',
            ['Save your work | Do this first if you can.', 'Restart | A full restart fixes many problems.', 'Check cables and power | Look for loose plugs.', 'Close heavy programs | Too many open programs slow a computer down.', 'Note any error message | Write it down or take a screenshot.', 'Raise a ticket | Include what you already tried.'],
            ['Should I reinstall software myself? | No. Ask IT first.'], 'computer,slow,restart'],
        ['Troubleshooting', 'Internet and Wi-Fi troubleshooting', 6, 'Get back online or give IT useful details.',
            ['Check other devices | If a phone also has no internet, the problem is the network, not your computer.', 'Check Wi-Fi is on | Make sure flight mode is off.', 'Reconnect | Forget the network and join again with the correct password.', 'Move closer | Weak signal causes slow pages.', 'Report it | Tell IT the room, the time and the network name.'],
            ['Why is the internet slow only for me? | It may be your device or the signal. Report it with details.'], 'wifi,internet,network'],
        ['Troubleshooting', 'Printer troubleshooting', 5, 'Fix common print problems.',
            ['Check the printer | Look for paper, toner and error lights.', 'Check the queue | Cancel stuck jobs and print once.', 'Choose the right printer | A wrong default printer is common.', 'Try another PC | This shows whether the fault is the printer or your computer.', 'Raise a ticket | Give the printer name and location.'],
            ['Can I fix a paper jam? | Yes, if it is safe and the printer is off. Never force it.'], 'printer,print,jam'],
        ['Troubleshooting', 'Email troubleshooting', 5, 'Sort out sending, receiving and sign-in problems.',
            ['Check you are online | Open a web page first.', 'Check the password | A recent password change must be updated on your phone too.', 'Check your storage | A full mailbox cannot receive mail.', 'Look in the junk folder | Real mail is sometimes filtered there.', 'Report it | Tell IT the exact error and when it began.'],
            ['I sent mail and nobody got it. Why? | Check the address and the sent items, then ask IT to trace it.'], 'email,mailbox,outlook'],
        ['Security', 'Password and account safety', 5, 'Keep your account yours.',
            ['Use a long password | A phrase of several words is stronger than a short complex one.', 'Use a different password for each service | One leak should not open everything.', 'Never share it | IT will never ask for your password.', 'Sign out on shared computers | Close the browser too.', 'Report a suspected leak at once | Tell IT so the account can be secured.'],
            ['Can IT see my password? | No. IT can reset it, not read it.'], 'password,account,security'],
        ['Security', 'Cybersecurity awareness', 6, 'Spot the common tricks and protect the organisation.',
            ['Be careful with unexpected mail | Check the sender before you click.', 'Hover before you click | The real address shows on hover.', 'Never enter your password from a link in an email | Type the address yourself.', 'Do not plug in unknown USB drives | They can carry malware.', 'Report anything odd | Forward suspicious mail to IT and then delete it.'],
            ['I clicked a bad link. What now? | Disconnect from the network if you can, then tell IT immediately. Speed matters.'], 'phishing,security,awareness'],
        ['Policies and onboarding', 'Software installation procedure', 4, 'How to get the software you need.',
            ['Check the catalogue first | The software may already be approved.', 'Request it | Use the Service catalogue or a ticket and say why you need it.', 'Wait for approval | IT checks licence and safety.', 'Let IT install it | Do not install software yourself.'],
            ['Why can I not install software? | Unapproved software is a security and licence risk.'], 'software,install,licence'],
        ['Policies and onboarding', 'Hardware support procedure', 4, 'What to do when equipment is faulty or needs replacing.',
            ['Stop using damaged equipment | Do not risk further damage.', 'Report it | Use My equipment, choose the item and report the fault, or raise a ticket.', 'Hand it in | IT may swap it for a spare.', 'Keep the reference | Use it for any follow up.'],
            ['Who pays for accidental damage? | That is a policy matter. Ask your manager or read the IT policies.'], 'hardware,repair,equipment'],
        ['Policies and onboarding', 'IT policies at a glance', 5, 'The rules that apply to everyone using IT.',
            ['Use IT for work | Follow your organisation rules on personal use.', 'Protect information | Keep confidential data off personal devices and unapproved services.', 'Respect licences | Use only approved software.', 'Report incidents | Tell IT about loss, theft or suspected breaches promptly.', 'Read the full policies | Find them in the Knowledge base or from HR.'],
            ['Where is the full policy text? | Ask IT or HR. This lesson is a summary only.'], 'policy,rules,compliance'],
        ['Policies and onboarding', 'New employee IT onboarding', 6, 'What a new starter should expect and do.',
            ['Collect your equipment | IT gives you a device and records it against your name.', 'Sign in and change your password | Follow IT guidance for the first sign-in.', 'Acknowledge your equipment | Open My equipment and confirm what you received.', 'Complete these lessons | Start with the orientation and security lessons.', 'Know how to get help | Use the Knowledge base, then the Helpdesk.'],
            ['Who sets up my accounts? | IT does, after HR confirms your start date.'], 'onboarding,new employee,starter'],
    ];
    public static function counts(): array {
        return ['lessons' => (int)Database::val('SELECT COUNT(*) FROM training_lessons WHERE is_sample=1'), 'categories' => (int)Database::val('SELECT COUNT(*) FROM learning_categories WHERE is_sample=1')];
    }
    /** @return array{0:int,1:int} [added, already there] */
    public static function load(int $by): array {
        $added = 0; $skipped = 0;
        Database::transaction(function () use ($by, &$added, &$skipped) {
            $cat = [];
            foreach (self::CATEGORIES as $i => [$n, $d]) {
                $id = Database::val('SELECT id FROM learning_categories WHERE name=?', [$n]);
                if (!$id) { $id = Database::insert('learning_categories', ['name' => $n, 'description' => $d, 'sort_order' => 100 + $i * 10, 'is_sample' => 1]); }
                $cat[$n] = (int)$id;
            }
            $order = (int)Database::val('SELECT COALESCE(MAX(sort_order),0) FROM training_lessons');
            foreach (self::LESSONS as [$c, $title, $min, $sum, $steps, $faqs, $tags]) {
                if (Database::val('SELECT 1 FROM training_lessons WHERE title=? AND is_sample=1', [$title])) { $skipped++; continue; }
                $order += 10;
                $id = Database::insert('training_lessons', ['title' => $title, 'summary' => $sum, 'category_id' => $cat[$c], 'duration_minutes' => $min, 'tags' => $tags, 'status' => 'draft', 'sort_order' => $order, 'is_sample' => 1, 'author_id' => $by, 'updated_by' => $by]);
                foreach ($steps as $i => $s) { [$t, $b] = array_pad(explode(' | ', $s, 2), 2, ''); Database::exec('INSERT INTO training_steps (lesson_id, position, title, body) VALUES (?,?,?,?)', [$id, $i + 1, $t, $b ?: null]); }
                foreach ($faqs as $i => $f) { [$q, $a] = explode(' | ', $f, 2); Database::exec('INSERT INTO training_faqs (lesson_id, position, question, answer) VALUES (?,?,?,?)', [$id, $i + 1, $q, $a]); }
                $added++;
            }
        });
        AuditService::log('training.samples_load', 'learning', null, "$added lessons"); return [$added, $skipped];
    }
    /** Removes starter lessons nobody has edited (version 1) and their progress. Returns how many. */
    public static function remove(): int {
        $n = Database::exec('DELETE FROM training_lessons WHERE is_sample=1 AND version=1');
        Database::exec('DELETE FROM learning_categories WHERE is_sample=1 AND id NOT IN (SELECT category_id FROM training_lessons WHERE category_id IS NOT NULL)');
        AuditService::log('training.samples_remove', 'learning', null, "$n lessons"); return (int)$n;
    }
}
