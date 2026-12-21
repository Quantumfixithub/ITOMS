<?php
namespace ITOMS;
class DashboardController extends Controller {
    public function index(): void {
        $uid = Auth::id(); $d = ['widgets' => [], 'charts' => [], 'recent' => []];
        $staff = Auth::can('tickets.view_all');
        if ($staff) { TicketService::escalateOverdue(); }
        if (Auth::can('loans.view_all') || Auth::can('loans.request')) { LoanService::refreshOverdue(); }
        $n = fn(string $sql, array $p = []) => (int)Database::val($sql, $p);
        // Tickets
        if (Auth::can('tickets.view')) {
            [$w, $p] = TicketService::visibleClause('t');
            $open = 't.status NOT IN ("resolved","closed","cancelled")';
            $d['widgets'][] = ['Open tickets', $n("SELECT COUNT(*) FROM tickets t WHERE $w AND $open", $p), '/tickets?status=active', 'info'];
            if ($staff) {
                $d['widgets'][] = ['Critical tickets', $n("SELECT COUNT(*) FROM tickets t WHERE $open AND t.priority='critical'"), '/tickets?priority=critical&status=active', 'bad'];
                $d['widgets'][] = ['Overdue tickets', $n("SELECT COUNT(*) FROM tickets t JOIN ticket_sla s ON s.ticket_id=t.id WHERE $open AND s.resolution_due_at<UTC_TIMESTAMP()"), '/tickets?overdue=1', 'warn'];
                $d['widgets'][] = ['Unassigned tickets', $n("SELECT COUNT(*) FROM tickets t WHERE $open AND t.assignee_id IS NULL"), '/tickets?assignee=none&status=active', 'warn'];
                $d['widgets'][] = ['Resolved this month', $n('SELECT COUNT(*) FROM tickets WHERE resolved_at >= DATE_FORMAT(UTC_TIMESTAMP(), "%Y-%m-01")'), '/tickets?status=resolved', 'ok'];
            }
            $d['charts']['ticket_trend'] = Database::all('SELECT DATE(created_at) d, COUNT(*) c FROM tickets t WHERE ' . $w . ' AND created_at >= DATE_SUB(UTC_DATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at) ORDER BY d', $p);
            $d['charts']['priority'] = Database::all("SELECT priority k, COUNT(*) c FROM tickets t WHERE $w AND $open GROUP BY priority", $p);
            $d['recent_tickets'] = Database::all("SELECT t.id, t.reference, t.subject, t.status, t.priority, t.updated_at FROM tickets t WHERE $w ORDER BY t.updated_at DESC LIMIT 6", $p);
        }
        if (Auth::can('assets.view')) {
            $d['widgets'][] = ['IT assets', $n('SELECT COUNT(*) FROM assets WHERE status NOT IN ("disposed")'), '/assets', 'info'];
            $d['widgets'][] = ['Under maintenance', $n('SELECT COUNT(*) FROM assets WHERE status="under_maintenance"'), '/assets?status=under_maintenance', 'warn'];
            $d['widgets'][] = ['Warranties ending in 60 days', $n('SELECT COUNT(*) FROM assets WHERE warranty_expiry BETWEEN UTC_DATE() AND DATE_ADD(UTC_DATE(), INTERVAL 60 DAY) AND status<>"disposed"'), '/reports/warranty', 'warn'];
            $d['charts']['asset_cat'] = Database::all('SELECT c.name k, COUNT(*) c FROM assets a JOIN asset_categories c ON c.id=a.category_id WHERE a.status<>"disposed" GROUP BY c.name ORDER BY c DESC LIMIT 8');
            $d['charts']['asset_cond'] = Database::all('SELECT asset_condition k, COUNT(*) c FROM assets WHERE status<>"disposed" GROUP BY asset_condition');
        }
        if (Auth::can('users.manage') || Auth::can('reports.view')) { $d['widgets'][] = ['Employees', $n('SELECT COUNT(*) FROM users WHERE status="active"'), Auth::can('users.manage') ? '/users' : '/reports', 'info']; }
        if (Auth::can('loans.view_all')) {
            $d['widgets'][] = ['Active loans', $n('SELECT COUNT(*) FROM loan_requests WHERE status IN ("checked_out","overdue")'), '/loans?status=checked_out', 'info'];
            $d['widgets'][] = ['Overdue loans', $n('SELECT COUNT(*) FROM loan_requests WHERE status="overdue"'), '/loans?status=overdue', 'bad'];
            $d['charts']['loans'] = Database::all('SELECT DATE_FORMAT(created_at,"%Y-%m") k, COUNT(*) c FROM loan_requests WHERE created_at >= DATE_SUB(UTC_DATE(), INTERVAL 5 MONTH) GROUP BY k ORDER BY k');
        } elseif (Auth::can('loans.request')) {
            $d['widgets'][] = ['My active loans', $n('SELECT COUNT(*) FROM loan_requests WHERE requester_id=? AND status IN ("approved","checked_out","overdue")', [$uid]), '/loans', 'info'];
        }
        if (Auth::can('monitoring.view')) {
            $d['widgets'][] = ['Services up', $n('SELECT COUNT(*) FROM monitored_services WHERE enabled=1 AND current_state IN ("operational","degraded")'), '/monitoring', 'ok'];
            $d['widgets'][] = ['Services down', $n('SELECT COUNT(*) FROM monitored_services WHERE enabled=1 AND current_state="down"'), '/monitoring', 'bad'];
            $d['widgets'][] = ['Active incidents', $n('SELECT COUNT(*) FROM incidents WHERE status<>"resolved"'), '/monitoring', 'bad'];
            $d['charts']['uptime'] = Database::all('SELECT DATE(checked_at) d, ROUND(100*SUM(state<>"down")/COUNT(*),1) p, COUNT(*) n FROM uptime_checks WHERE checked_at >= DATE_SUB(UTC_DATE(), INTERVAL 13 DAY) GROUP BY DATE(checked_at) ORDER BY d');
        }
        if (Auth::can('audit.view')) { $d['recent'] = Database::all('SELECT a.action, a.entity, a.entity_id, a.detail, a.created_at, u.full_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.action NOT LIKE "login.%" ORDER BY a.id DESC LIMIT 8'); }
        $d['my_loans'] = Auth::can('loans.request') && !Auth::can('loans.view_all') ? Database::all('SELECT id, reference, status, expected_return FROM loan_requests WHERE requester_id=? ORDER BY id DESC LIMIT 4', [$uid]) : [];
        $d['unauth_note'] = !$d['widgets'];
        $this->view('dashboard/index', $d);
    }
    public function notifications(): void {
        $rows = Database::all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 60', [Auth::id()]);
        $this->view('dashboard/notifications', ['rows' => $rows]);
    }
    public function readNotifications(): void {
        Database::exec('UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND read_at IS NULL', [Auth::id()]);
        Response::back('/notifications');
    }
}
