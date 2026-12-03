<?php
/**
 * @author Kevin Fraser / ChatGPT
 * @since 20250409
 */
$path_to_root = "../..";
include_once($path_to_root . "/includes/session.inc");
$page_security = 'SA_BANKACCOUNT';

include_once($path_to_root . "/gl/includes/gl_ui.inc");
include_once($path_to_root . "/modules/bank_import/includes/pdata.inc");
require_once __DIR__ . '/includes/logging.inc';
require_once __DIR__ . '/includes/module_menu.inc';

$js = '';
if ($use_popup_windows)
	$js .= get_js_open_window(800, 500);
if ($use_date_picker)
	$js .= get_js_date_picker();

page(_($help_context = "Manage Partners Bank Accounts"), false, false, '', $js);

bank_import_render_module_menu(__DIR__);

$types = array(
    PT_CUSTOMER => _("Customer"),
    PT_SUPPLIER => _("Supplier"),
);

$partnerType = $_POST['partner_type'] ?? '';
$partnerId   = $_POST['partner_id'] ?? '';
$partnerDetailId = $_POST['partner_detail_id'] ?? '';
$partnerData = $_POST['data'] ?? '';

//----------------------------------------------------------------------------------------
if (list_updated('partner_detail_id')) {
    $br = get_branch(get_post('partner_detail_id'));
    $_POST['partner_id'] = $br['debtor_no'];
    $partnerId = $_POST['partner_id'];
    $Ajax->activate('partner_id');
}

if (isset($_POST['_partner_type_update'])) {
    $_POST['partner_id'] = '';
    $_POST['data'] = '';
    $partnerId = '';
    $partnerData = '';
    $Ajax->activate('partner');
    set_focus('data');
}

//-----------------------------------------------------------------------------------------------
if (isset($_POST['process'])) {
    $ok = set_partner_data(
        $_POST['partner_id'] ?? '',
        $_POST['partner_type'] ?? '',
        $_POST['partner_detail_id'] ?? '',
        $_POST['data'] ?? ''
    );

    if ($ok) {
        display_notification(_('Partner data updated.'));
    } else {
        display_error(_('Partner data could not be saved. Check the module log for details.'));
        bank_import_log('error', 'Partner bank data update failed', [
            'partner_id' => $_POST['partner_id'] ?? '',
            'partner_type' => $_POST['partner_type'] ?? '',
            'partner_detail_id' => $_POST['partner_detail_id'] ?? '',
        ]);
    }
}

//-----------------------------------------------------------------------------------------------

start_form();

div_start('partner');

start_table(TABLESTYLE2, "width='90%'");

start_row();
label_cell(_("Choose: "));
echo '<td>' . array_selector('partner_type', $partnerType, $types, ['select_submit' => true]) . '</td>';
end_row();

switch ($partnerType) {
    case PT_SUPPLIER:
        supplier_list_row(_("Supplier:"), 'partner_id', null, false, true, false, true);
        $_POST['partner_detail_id'] = ANY_NUMERIC;
        hidden('partner_detail_id');
        break;

    case PT_CUSTOMER:
        customer_list_row(_("Customer:"), 'partner_id', null, false, true, false, true);

        if (db_customer_has_branches($partnerId)) {
            customer_branches_list_row(
                _("Branch:"),
                $partnerId,
                'partner_detail_id',
                null,
                false,
                true,
                true,
                true
            );
        } else {
            $_POST['partner_detail_id'] = ANY_NUMERIC;
            hidden('partner_detail_id');
        }
        break;

    default:
        start_row();
        label_cell(_("Choose a partner type to continue."), 'colspan=2');
        end_row();
        break;
}

// Second section of the table
$data = get_partner_data($partnerId, $partnerType, $partnerDetailId);
if (!empty($data)) {
    $partnerData = $data['data'];
    $_POST['data'] = $partnerData;
}

textarea_row(_("IBAN(S):"), 'data', $partnerData, 50, 3);

end_table(2);

div_end();

submit_center_first('process', _("Update"), '', 'default');

end_form();

//------------------------------------------------------------------------------------------------

end_page();
