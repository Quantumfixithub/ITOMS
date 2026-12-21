<?php
// Fixed application constants. Nothing secret lives here.
const ITOMS_VERSION = '1.0.0';
const ITOMS_NAME = 'IT Operations Management System';

const ITOMS_SCHEMA_VERSION = 13; // highest numbered file in database/migrations
const TICKET_STATUSES = ['new'=>'New','open'=>'Open','assigned'=>'Assigned','in_progress'=>'In Progress','pending_user'=>'Pending user','pending_vendor'=>'Pending vendor','pending_approval'=>'Pending approval','resolved'=>'Resolved','closed'=>'Closed','reopened'=>'Reopened','cancelled'=>'Cancelled'];
/** Statuses where the ticket still needs work. */
const TICKET_ACTIVE = ['new','open','assigned','in_progress','pending_user','pending_vendor','pending_approval','reopened'];
const TICKET_PENDING = ['pending_user','pending_vendor','pending_approval'];
/** Allowed moves. Resolving and closing have their own rules in TicketService (structured resolution, requester confirmation). */
const TICKET_TRANSITIONS = [
  'new' => ['open','assigned','in_progress','pending_user','pending_vendor','pending_approval','resolved','cancelled'],
  'open' => ['assigned','in_progress','pending_user','pending_vendor','pending_approval','resolved','cancelled'],
  'assigned' => ['open','in_progress','pending_user','pending_vendor','pending_approval','resolved','cancelled'],
  'in_progress' => ['assigned','pending_user','pending_vendor','pending_approval','resolved','cancelled'],
  'pending_user' => ['in_progress','assigned','pending_vendor','pending_approval','resolved','cancelled'],
  'pending_vendor' => ['in_progress','assigned','pending_user','pending_approval','resolved','cancelled'],
  'pending_approval' => ['in_progress','assigned','pending_user','pending_vendor','resolved','cancelled'],
  'resolved' => ['closed','reopened'],
  'closed' => ['reopened'],
  'reopened' => ['assigned','in_progress','pending_user','pending_vendor','pending_approval','resolved','cancelled'],
  'cancelled' => ['reopened'],
];
const TICKET_IMPACT = ['low'=>'Low (one person)','medium'=>'Medium (a team)','high'=>'High (a department or more)'];
const TICKET_URGENCY = ['low'=>'Low (can wait)','medium'=>'Medium (this week)','high'=>'High (blocking work now)'];
const TICKET_CONTACT = ['email'=>'Email','phone'=>'Phone','in_person'=>'In person','any'=>'Any'];
const TICKET_OUTCOMES = ['fixed'=>'Fixed','workaround'=>'Workaround applied','no_fault_found'=>'No fault found','user_error'=>'User error / training','duplicate'=>'Duplicate','not_reproducible'=>'Could not reproduce','other'=>'Other'];
const WORK_TYPES = ['diagnosis'=>'Diagnosis','repair'=>'Repair','remote_support'=>'Remote support','site_visit'=>'Site visit','testing'=>'Testing','vendor_contact'=>'Vendor contact','waiting'=>'Waiting','other'=>'Other'];
const TICKET_PRIORITIES = ['low'=>'Low','medium'=>'Medium','high'=>'High','critical'=>'Critical'];
const ASSET_STATUSES = ['available'=>'Available','assigned'=>'Assigned','on_loan'=>'On Loan','under_maintenance'=>'Under Maintenance','damaged'=>'Damaged','lost'=>'Lost','stolen'=>'Stolen','retired'=>'Retired','disposed'=>'Disposed'];
const LICENCE_TYPES = ['per_user'=>'Per user','per_device'=>'Per device','site'=>'Site licence','subscription'=>'Subscription','open_source'=>'Open source'];
const ASSET_CONDITIONS = ['new'=>'New','good'=>'Good','fair'=>'Fair','poor'=>'Poor','broken'=>'Broken'];
const LOAN_STATUSES = ['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected','checked_out'=>'Checked out','returned'=>'Returned','overdue'=>'Overdue','cancelled'=>'Cancelled'];
const SERVICE_STATES = ['operational'=>'Operational','degraded'=>'Degraded','down'=>'Down','unknown'=>'Unknown'];
const SERVICE_KINDS = ['website'=>'Website','cloud'=>'Cloud service','api'=>'API','other'=>'Other'];
const KB_STATUSES = ['draft'=>'Draft','in_review'=>'In review','published'=>'Published','archived'=>'Archived'];

const UPLOAD_MAX_BYTES = 4194304; // 4 MB, safe for InfinityFree
const TRAIN_UPLOAD_ALLOWED = ['pdf'=>['application/pdf','pdf'],'png'=>['image/png','image'],'jpg'=>['image/jpeg','image'],'jpeg'=>['image/jpeg','image'],'gif'=>['image/gif','image'],'mp4'=>['video/mp4','video'],'webm'=>['video/webm','video']];
const UPLOAD_ALLOWED = ['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','pdf'=>'application/pdf','txt'=>'text/plain','log'=>'text/plain'];


const CF_TYPES = ['text'=>'Short text','textarea'=>'Long text','number'=>'Number','date'=>'Date','dropdown'=>'Dropdown','checkbox'=>'Tick box','yesno'=>'Yes / No','url'=>'Web link'];

// Phase 9: ITSM
const PROBLEM_STATUSES = ['new'=>'New','investigating'=>'Investigating','known_error'=>'Known error','resolved'=>'Resolved','closed'=>'Closed'];
const PROBLEM_TRANSITIONS = ['new'=>['investigating','closed'],'investigating'=>['known_error','resolved','closed'],'known_error'=>['investigating','resolved','closed'],'resolved'=>['closed','investigating'],'closed'=>['investigating']];
const CHANGE_TYPES = ['standard'=>'Standard (routine, pre-agreed)','normal'=>'Normal','emergency'=>'Emergency'];
const CHANGE_RISKS = ['low'=>'Low','medium'=>'Medium','high'=>'High'];
const CHANGE_STATUSES = ['draft'=>'Draft','submitted'=>'Waiting for approval','approved'=>'Approved','rejected'=>'Rejected','scheduled'=>'Scheduled','implementing'=>'In progress','completed'=>'Completed','failed'=>'Failed','cancelled'=>'Cancelled'];
const CHANGE_TRANSITIONS = ['draft'=>['submitted','cancelled'],'submitted'=>['approved','rejected','draft','cancelled'],'approved'=>['scheduled','implementing','cancelled'],'rejected'=>['draft','cancelled'],'scheduled'=>['implementing','approved','cancelled'],'implementing'=>['completed','failed'],'completed'=>[],'failed'=>[],'cancelled'=>[]];
