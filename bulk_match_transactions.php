<?php
/**********************************************************************
    Bulk Match Processing: review and bulk-mark re-imported duplicate
    staged transactions against an existing FrontAccounting journal entry.

    Released under the terms of the GNU General Public License, GPL,
    as published by the Free Software Foundation; either version 3 of
    the License, or (at your option) any later version.
**********************************************************************/
$page_security = 'SA_BANKTRANSVIEW';
$path_to_root = "../..";

include($path_to_root . "/includes/session.inc");
include_once($path_to_root . "/includes/date_functions.inc");
include_once($path_to_root . "/includes/ui.inc");

include_once($path_to_root . "/modules/bank_import/includes/bulk_match.inc");

$menu = new \Ksfraser\FaBankImport\Views\ModuleMenuView();
$menu->renderMenu();

/**
 * Read optional report filters from the request.
 *
 * @return array<string,string|int|null>
 */
function bulk_match_request_filters(): array
{
    return array(
        'bank'        => isset($_GET['bank']) ? (string) $_GET['bank'] : '',
        'account'     => isset($_GET['account']) ? (string) $_GET['account'] : '',
        'statement_id'=> isset($_GET['statement_id']) ? (string) $_GET['statement_id'] : '',
        'date_from'   => isset($_GET['date_from']) ? (string) $_GET['date_from'] : '',
        'date_to'     => isset($_GET['date_to']) ? (string) $_GET['date_to'] : '',
        'file_id'     => isset($_GET['file_id']) ? (int) $_GET['file_id'] : 0,
    );
}

/**
 * Build the WHERE clause for candidate queries.
 *
 * @param array $filters
 * @return string SQL WHERE fragment without the leading WHERE keyword.
 */
function bulk_match_candidate_where(array $filters): string
{
    $clauses = array('t.status = 0', 't.fa_trans_no = 0');

    if ($filters['bank'] !== '') {
        $clauses[] = "s.bank = " . db_escape($filters['bank']);
    }
    if ($filters['account'] !== '') {
        $clauses[] = "s.account = " . db_escape($filters['account']);
    }
    if ($filters['statement_id'] !== '') {
        $clauses[] = "s.statementId = " . db_escape($filters['statement_id']);
    }
    if ($filters['date_from'] !== '') {
        $clauses[] = "s.smtDate >= " . db_escape(date2sql($filters['date_from']));
    }
    if ($filters['date_to'] !== '') {
        $clauses[] = "s.smtDate <= " . db_escape(date2sql($filters['date_to']));
    }
    if ((int) $filters['file_id'] > 0) {
        $clauses[] = "fs.file_id = " . (int) $filters['file_id'];
    }

    return implode(' AND ', $clauses);
}

/**
 * Find unprocessed staged transactions that duplicate a processed,
 * JE-linked transaction from a different statement/file.
 *
 * @param array $filters
 * @return array<int,array>
 */
function bulk_match_candidates(array $filters): array
{
    $where = bulk_match_candidate_where($filters);

    $sql = "
        SELECT t.id, t.smt_id, s.statementId, s.bank, s.account, s.smtDate, s.currency,
               t.valueTimestamp, t.entryTimestamp, t.account AS tx_account, t.accountName,
               t.transactionType, t.transactionCode, t.transactionCodeDesc, t.transactionDC,
               t.transactionAmount, t.transactionTitle, t.memo, t.fitid, t.acctid,
               t.merchant, t.category, t.checknumber,
               t.matchinfo,
               GROUP_CONCAT(DISTINCT uf.original_filename ORDER BY uf.original_filename SEPARATOR ', ') AS source_files
        FROM " . TB_PREF . "bi_transactions t
        JOIN " . TB_PREF . "bi_statements s ON s.id = t.smt_id
        LEFT JOIN " . TB_PREF . "bi_file_statements fs ON fs.statement_id = s.id
        LEFT JOIN " . TB_PREF . "bi_uploaded_files uf ON uf.id = fs.file_id
        WHERE {$where}
          AND EXISTS (
            SELECT 1 FROM " . TB_PREF . "bi_transactions p
            WHERE p.status = 1
              AND p.fa_trans_no > 0
              AND p.smt_id <> t.smt_id
              AND p.acctid = t.acctid
              AND p.transactionCode = t.transactionCode
              AND p.valueTimestamp = t.valueTimestamp
              AND ROUND(p.transactionAmount, 2) = ROUND(t.transactionAmount, 2)
              AND p.transactionDC = t.transactionDC
              AND p.transactionType = t.transactionType
              AND TRIM(UPPER(p.transactionTitle)) = TRIM(UPPER(t.transactionTitle))
              AND TRIM(UPPER(p.memo)) = TRIM(UPPER(t.memo))
          )
        GROUP BY t.id
        ORDER BY s.stmtDate DESC, s.statementId, t.id";

    $result = db_query($sql, "Could not list bulk match candidates");
    $rows = array();
    while ($row = db_fetch_assoc($result)) {
        $rows[(int) $row['id']] = $row;
    }

    return $rows;
}

/**
 * Find the most recent processed JE-linked duplicate for one candidate.
 *
 * @param array $candidate
 * @return array|false
 */
function bulk_match_find_master(array $candidate)
{
    $sql = "
        SELECT p.id, p.smt_id, ps.statementId, ps.bank, ps.account, ps.smtDate,
               p.fa_trans_type, p.fa_trans_no,
               GROUP_CONCAT(DISTINCT uf2.original_filename ORDER BY uf2.original_filename SEPARATOR ', ') AS source_files
        FROM " . TB_PREF . "bi_transactions p
        JOIN " . TB_PREF . "bi_statements ps ON ps.id = p.smt_id
        LEFT JOIN " . TB_PREF . "bi_file_statements fs2 ON fs2.statement_id = ps.id
        LEFT JOIN " . TB_PREF . "bi_uploaded_files uf2 ON uf2.id = fs2.file_id
        WHERE p.status = 1
          AND p.fa_trans_no > 0
          AND p.smt_id <> " . (int) $candidate['smt_id'] . "
          AND p.acctid = " . db_escape($candidate['acctid']) . "
          AND p.transactionCode = " . db_escape($candidate['transactionCode']) . "
          AND p.valueTimestamp = " . db_escape($candidate['valueTimestamp']) . "
          AND ROUND(p.transactionAmount, 2) = ROUND(" . db_escape($candidate['transactionAmount']) . ", 2)
          AND p.transactionDC = " . db_escape($candidate['transactionDC']) . "
          AND p.transactionType = " . db_escape($candidate['transactionType']) . "
          AND TRIM(UPPER(p.transactionTitle)) = TRIM(UPPER(" . db_escape($candidate['transactionTitle']) . "))
          AND TRIM(UPPER(p.memo)) = TRIM(UPPER(" . db_escape($candidate['memo']) . "))
        ORDER BY p.id DESC
        LIMIT 1";

    $result = db_query($sql, "Could not find matched duplicate master");
    return db_fetch_assoc($result) ?: false;
}

/**
 * Handle an explicit bulk mark request.
 *
 * @param array $candidates All candidate rows keyed by id.
 * @return int Number of transactions marked.
 */
function bulk_match_handle_submit(array $candidates): int
{
    if (empty($_POST['bulk_match']) || empty($_POST['mark_ids']) || !is_array($_POST['mark_ids'])) {
        return 0;
    }

    $marked = 0;
    foreach ($_POST['mark_ids'] as $rawId) {
        $id = (int) $rawId;
        if (!isset($candidates[$id]) || $candidates[$id]['status'] != 0) {
            continue;
        }

        $candidate = $candidates[$id];
        $master = bulk_match_find_master($candidate);
        if (!$master) {
            continue;
        }

        $note = "Bulk matched duplicate of statement " . $master['statementId']
            . " (source file(s): " . $master['source_files'] . ")";

        db_query(
            "UPDATE " . TB_PREF . "bi_transactions
             SET status = 1,
                 matched = 1,
                 fa_trans_type = " . (int) $master['fa_trans_type'] . ",
                 fa_trans_no = " . (int) $master['fa_trans_no'] . ",
                 matchinfo = " . db_escape($note) . "
             WHERE id = " . $id,
            "Could not bulk mark transaction $id"
        );
        $marked++;
    }

    return $marked;
}

$filters = bulk_match_request_filters();
$marked = bulk_match_handle_submit(bulk_match_candidates($filters));
if ($marked > 0) {
    display_notification(sprintf(_("Marked %d transaction(s) as matched duplicates."), $marked));
    header("Location: " . $_SERVER['PHP_SELF'] . "?" . http_build_query($filters));
    exit;
}

$candidates = bulk_match_candidates($filters);

start_table(TABLESTYLE2);
start_row();
label_cell(_("Bulk Match Processing"), "class='tableheader'");
end_row();

start_row();
label_cell(_("Show re-imported staged transactions identical to an already processed JE-linked transaction, except for source statement/file."), "class='label'");
end_row();

start_row();
label_cell(_("Filters"), "class='label'");
echo "<td><table border=0 cellpadding=2>";
$td = "";
$td .= "<tr><td>" . _("Bank") . ":</td><td><input type='text' name='bank' value='" . htmlentities((string) $filters['bank'], ENT_QUOTES, 'UTF-8') . "' /></td>";
$td .= "<td>" . _("Account") . ":</td><td><input type='text' name='account' value='" . htmlentities((string) $filters['account'], ENT_QUOTES, 'UTF-8') . "' /></td>";
$td .= "<td>" . _("Statement ID") . ":</td><td><input type='text' name='statement_id' value='" . htmlentities((string) $filters['statement_id'], ENT_QUOTES, 'UTF-8') . "' /></td></tr>";
$td .= "<tr><td>" . _("From date") . ":</td><td><input type='text' name='date_from' value='" . htmlentities((string) $filters['date_from'], ENT_QUOTES, 'UTF-8') . "' /></td>";
$td .= "<td>" . _("To date") . ":</td><td><input type='text' name='date_to' value='" . htmlentities((string) $filters['date_to'], ENT_QUOTES, 'UTF-8') . "' /></td>";
$td .= "<td><input type='submit' name='refresh' value='" . _("Refresh") . "' /></td></tr>";
$td .= "</table>";
echo $td . "</td></tr>";
end_row();

if ($marked > 0 || !empty($candidates)) {
    start_form();
    start_table(TABLESTYLE2);
    $header = array(
        _("Mark"),
        _("Statement"),
        _("Statement date"),
        _("Source file(s)"),
        _("Date"),
        _("Type"),
        _("Code"),
        _("Amount"),
        _("Title / Memo"),
        _("Account ID"),
        _("JE type"),
        _("JE no."),
        _("Score"),
    );
    table_header($header);

    foreach ($candidates as $candidate) {
        $master = bulk_match_find_master($candidate);
        if (!$master) {
            continue;
        }

        $score = bulk_match_score($candidate, $master);
        $jeLink = $master['fa_trans_type'] && $master['fa_trans_no']
            ? "<a href='../../gl/view/gl_trans_view.php?type_id=" . (int) $master['fa_trans_type'] . "&amp;trans_no=" . (int) $master['fa_trans_no'] . "'>" . (int) $master['fa_trans_type'] . "/" . (int) $master['fa_trans_no'] . "</a>"
            : "—";

        start_row();
        echo "<td><input type='checkbox' name='mark_ids[]' value='" . (int) $candidate['id'] . "' /></td>";
        echo "<td>" . htmlentities($candidate['statementId'], ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities(date("Y-m-d", strtotime($candidate['smtDate'])), ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities($candidate['source_files'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities(date("Y-m-d H:i", strtotime($candidate['valueTimestamp'])), ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities($candidate['transactionType'], ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities($candidate['transactionCode'], ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities(number_format((float) $candidate['transactionAmount'], 2), ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities($candidate['transactionTitle'] . " / " . $candidate['memo'], ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . htmlentities($candidate['acctid'], ENT_QUOTES, 'UTF-8') . "</td>";
        echo "<td>" . $jeLink . "</td>";
        echo "<td>" . (int) $score . "</td>";
        end_row();
    }
    end_table(1);

    if (count($candidates) > 0) {
        echo "<br />";
        submit_cells('bulk_match', _("Mark selected as matched"));
    } else {
        display_notification(_("No re-imported duplicate candidates match the current filters."));
    }
    end_form();
} else {
    display_notification(_("No re-imported duplicate candidates match the current filters."));
}

end_table(1);
