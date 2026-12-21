<?php

// Ensure relative paths resolve from this module directory (FA expects $path_to_root to be a web-relative path).
chdir(__DIR__);

// Load configuration
$config_file = __DIR__ . '/config.php';
if (file_exists($config_file)) {
    $config = include $config_file;
} else {
    // Fallback configuration
    $config = [
        'fa_root' => '../..',
        'debug' => true
    ];
}

// Dynamic path resolution for FA installation
$path_to_root = $config['fa_root'];

// Check if FA includes exist at the configured location
$fa_includes_path = $path_to_root . "/includes/session.inc";
if (!file_exists($fa_includes_path)) {
    // Try alternative paths — config fa_paths first, then auto-detect
    $alternative_paths = [];
    if (!empty($config['fa_paths']) && is_array($config['fa_paths'])) {
        $alternative_paths = $config['fa_paths'];
    }
    // Auto-detect fallbacks for common layouts
    $auto_detect = [
        '../../accounting',
        '../accounting',
        '../../infra/accounting',
        '../infra/accounting',
        '../..',
    ];
    $alternative_paths = array_merge($alternative_paths, $auto_detect);
    // Deduplicate while preserving order
    $alternative_paths = array_values(array_unique($alternative_paths));

    $tried_paths = [$path_to_root];
    $found = false;
    foreach ($alternative_paths as $test_path) {
		// Never use absolute filesystem paths for $path_to_root; it is used to build web URLs (CSS/JS/images).
		if (preg_match('/^[A-Za-z]:\\\\|^\//', $test_path)) {
			continue;
		}
		$tried_paths[] = $test_path;
		if (file_exists($test_path . "/includes/session.inc")) {
			$path_to_root = $test_path;
			$found = true;
			break;
		}
    }

    // If still not found, provide helpful error
    if (!$found) {
        if ($config['debug']) {
            die("ERROR: FrontAccounting includes not found. Please check your config.php file and ensure FA_ROOT points to a valid FrontAccounting installation. Tried paths: " . implode(', ', $tried_paths) . ". Create config.php from config.example.php");
        } else {
            die("System configuration error. Please contact administrator.");
        }
    }
}

$page_security = 'SA_SALESTRANSVIEW';
include_once( __DIR__  . "/vendor/autoload.php");
include_once($path_to_root . "/includes/date_functions.inc");
include_once($path_to_root . "/includes/session.inc");

// Include Command Pattern Bootstrap (handles POST actions via CommandDispatcher)
require_once(__DIR__ . '/src/Ksfraser/FaBankImport/command_bootstrap.php');

// HTML library imports
use Ksfraser\HTML\Elements\HtmlForm;
use Ksfraser\HTML\Elements\HtmlDiv;
use Ksfraser\HTML\Elements\HtmlTable;
use Ksfraser\HTML\Elements\HtmlTableHead;
use Ksfraser\HTML\Elements\HtmlTableRow;
use Ksfraser\HTML\Elements\HtmlTableBody;
use Ksfraser\HTML\Elements\HtmlTh;
use Ksfraser\HTML\Elements\HtmlString;
use Ksfraser\HTML\Elements\HtmlRaw;
use Ksfraser\HTML\Elements\HtmlAttribute;

include_once($path_to_root . "/includes/ui/ui_input.inc");
include_once($path_to_root . "/includes/ui/ui_lists.inc");
include_once($path_to_root . "/includes/ui/ui_globals.inc");
include_once($path_to_root . "/includes/ui/ui_controls.inc");
include_once($path_to_root . "/includes/ui/items_cart.inc");
include_once($path_to_root . "/includes/data_checks.inc");


include_once($path_to_root . "/modules/bank_import/includes/includes.inc");
include_once($path_to_root . "/modules/bank_import/includes/pdata.inc");
require_once __DIR__ . '/includes/logging.inc';
require_once __DIR__ . '/includes/module_menu.inc';

//20240316
//	QE is working.
//	BT is working.

//TODO:
//	Audit routine to ensure that all processed entries match what they are allocated to
//		For example if an entry says it matches JE XXX, ensure that the dates are close, and the amount is exact.
//TODO:
//	Audit that no 2 transactions point to the same type+number.  
// 		i.e. recurring payments aren't matched to the same payment.
//			During the insert/update we should make sure this dupe doesn't pre-exist before doing the update.
//TODO:
//	Make sure that all Processing (i.e. bi_transactions is having status set to 1) triggers a reload/re-search
//TODO:
//	Ensure pre_dbwrite and post_dbwrite are called on all updates so that other modules can also be triggered
//		Using the built in FA routines probably does this.  If we have any non FA db writes we need to add them there.
//TODO:
//	(INT01) Craft the ability to write to other sets of books held in a separate FA company
//		This would probably be best through an API (REST/SOAP).  Does the SLIM API already write where we need to?
//		We would need a config to set up a target set of books 
//			URL, username, password (or OAUTH tokens)
//		We would need granular matching.  We don't want to replicate all transactions to a second set
//			e.g. deposits into CIBC account from Square Up is most likely FHS related.  We have a history in partner data for this BT.
//	 		e.g. using the QE for FHS expense/reimbursement should try to match entries for date/amount in the FHS books and if not there create.
//			e.g. Marcia's CM payments or commissions should match/create entries in that specific set of books from our household books.
//TODO:
//		(INT02) Is there a way to trap on GL Accounts being created and propogate those between sets of books?
//			I use the account codes that appear on the CRA T1 for easy matching for business expenses.  If I create a code in one set of books chances are it needs to be in ALL business sets of books
// 			REST/SOAP?
//			reuse the config from INT01 above
//			pre-create check that the other sets of books don't already have this code.
//TODO:
//		(INT03) creation of bank accounts across multiple sets of books
// 	 	 	We would need to be able to select which sets of books to propogate the creation.	 
//			reuse the config from INT01 above
//			Have a 1 stop creation of a new bank account AND related GL account.
//				Integrate with INT02 to propogate.  Would need pre-create checking of the other accounts to ensure the Bank Account and GL code aren't already in use.


$js = "";
if ($use_popup_windows)
	$js .= get_js_open_window(900, 500);
if ($use_date_picker)
	$js .= get_js_date_picker();
// Ensure select changes submit the full form while preserving pagination state
// preserveSubmit(sel) will ensure a hidden input named 'current_page' exists
// so that select-triggered submits (partnerType etc.) do not reset the page to 1.
// (Ported from prod-bank-import-2025 hotfix f624467 — dropped by the refactor merge)
$js .= "<script>function preserveSubmit(sel){try{var f=sel.form; if(!f) return; var cp = f.querySelector('input[name=\'current_page\']'); if(!cp){cp=document.createElement('input'); cp.type='hidden'; cp.name='current_page'; cp.value='" . (isset($_POST['current_page']) ? (int)$_POST['current_page'] : 1) . "'; f.appendChild(cp);} f.submit();}catch(e){console && console.error(e);} }</script>";

page(_($help_context = "Bank Transactions"), @$_GET['popup'], false, "", $js);


	bank_import_render_module_menu(__DIR__);

// REFACTOR STEP 1 COMPLETE: Replaced hardcoded array with PartnerTypeConstants::getAll()
// Previous code (array) replaced by PartnerTypeConstants class - See commit/PR for details
// Test: tests/unit/ProcessStatementsPartnerTypesTest.php (16 tests, 110 assertions - ALL PASSING)
// This provides dynamic partner type discovery while maintaining backward compatibility
$optypes = \Ksfraser\PartnerTypeConstants::getAll();
// TODO END STEP 1
/*
// Load operation types from registry (session-cached)
require_once('OperationTypes/OperationTypesRegistry.php');
use KsfBankImport\OperationTypes\OperationTypesRegistry;
$optypes = OperationTypesRegistry::getInstance()->getTypes();
*/

include_once($path_to_root . "/modules/ksf_modules_common/defines.inc.php");	//$trans_types_readable

require_once(__DIR__ . '/class.bank_import_controller.php');
	try {
		$bi_controller = new bank_import_controller();	//no vars for constructor.
	} catch( Throwable $e )
	{
		display_error(_('The Bank Import controller could not be started. Check the module log for details.'));
		bank_import_log('error', 'Bank Import controller failed to start', [
			'exception' => get_class($e),
			'message' => $e->getMessage(),
			'file' => $e->getFile(),
			'line' => $e->getLine(),
		]);
		end_page();
		return;
	}


//---------------------------------------------------------------------------------
//--------------Unset (Reset) a Transaction----------------------------------------
//---------------------------------------------------------------------------------
// NOTE: The command_bootstrap.php file (included above) handles these four POST actions:
//   - UnsetTrans: Resets transaction status (via UnsetTransactionCommand)
//   - AddCustomer: Creates customer from transaction (via AddCustomerCommand)
//   - AddVendor: Creates vendor/supplier from transaction (via AddVendorCommand)
//   - ToggleTransaction: Toggles debit/credit indicator (via ToggleDebitCreditCommand)
//
// The bootstrap file:
//   1. Initializes the DI container with all dependencies
//   2. Registers the CommandDispatcher
//   3. Handles POST actions using Command Pattern (if USE_COMMAND_PATTERN = true)
//   4. Falls back to legacy bi_controller methods (if USE_COMMAND_PATTERN = false)
//
// To toggle between new Command Pattern and legacy code, set USE_COMMAND_PATTERN in config.
// For now, both paths are supported for backward compatibility.
//---------------------------------------------------------------------------------

// Legacy fallback handlers (only used if USE_COMMAND_PATTERN = false)
if (!defined('USE_COMMAND_PATTERN') || USE_COMMAND_PATTERN === false) {
	// Unset (Reset) a Transaction
	unset($k, $v);
	if( isset( $_POST['UnsetTrans'] ) )
	{
		$bi_controller->unsetTrans();
	}

/*----------------------------------------------------------------------------------------------*/
/*------------------------Add Customer----------------------------------------------------------*/
/*----------------------------------------------------------------------------------------------*/

	 //display_notification( __LINE__ );
if (isset($_POST['AddCustomer'])) 
{
	$bi_controller->addCustomer();
}
/*----------------------------------------------------------------------------------------------*/
/*-------------------Add Vendor-----------------------------------------------------------------*/
/*----------------------------------------------------------------------------------------------*/
	 //display_notification( __LINE__ );
if (isset($_POST['AddVendor'])) 
{
	$bi_controller->addVendor();
}
	 //display_notification( __FILE__ . "::" . __LINE__ );
if (isset($_POST['ToggleTransaction'])) 
{
	$bi_controller->toggleDebitCredit();
	bank_import_display_debug('ToggleTransaction submitted', ['post' => $_POST]);
}
/*----------------------------------------------------------------------------------------------*/
/*-------------------Process Both Sides of Paired Bank Transfer---------------------------------*/
/*----------------------------------------------------------------------------------------------*/
if ( isset( $_POST['ProcessBothSides'] ) ) {
	$k = key($_POST['ProcessBothSides']);
	$v = current($_POST['ProcessBothSides']);	//K is index (first transaction ID)
	if (isset($k) && isset($v)) 
	{
		try {
			// Use new PairedTransferProcessor service
			require_once(__DIR__ . '/Services/PairedTransferProcessor.php');
			require_once(__DIR__ . '/Services/BankTransferFactory.php');
			require_once(__DIR__ . '/Services/BankTransferFactoryInterface.php');
			require_once(__DIR__ . '/Services/TransactionUpdater.php');
			require_once(__DIR__ . '/Services/TransferDirectionAnalyzer.php');
			require_once(__DIR__ . '/class.bi_transactions.php');
			require_once(__DIR__ . '/VendorListManager.php');
			require_once(__DIR__ . '/OperationTypes/OperationTypesRegistry.php');
			
			// Get dependencies
			$bit = new bi_transactions_model();
			$vendorList = \KsfBankImport\VendorListManager::getInstance()->getVendorList();
			$optypes = \KsfBankImport\OperationTypes\OperationTypesRegistry::getInstance()->getTypes();
			
			// Create service instances
			$factory = new \KsfBankImport\Services\BankTransferFactory();
			$updater = new \KsfBankImport\Services\TransactionUpdater();
			$analyzer = new \KsfBankImport\Services\TransferDirectionAnalyzer();
			
			// Create processor with dependencies
			$processor = new \KsfBankImport\Services\PairedTransferProcessor(
				$bit,
				$vendorList,
				$optypes,
				$factory,
				$updater,
				$analyzer
			);
			
			// Process the paired transfer
			$result = $processor->processPairedTransfer($k);
			
			// Display success notification
			display_notification("<span style='color: green; font-weight: bold;'>✓ Paired Bank Transfer Processed Successfully!</span>");
			display_notification("Both sides of the transfer have been recorded:");
			display_notification("<a target=_blank href='../../gl/view/gl_trans_view.php?type_id=" . $result['trans_type'] . "&trans_no=" . $result['trans_no'] . "'>View GL Entry</a>" );
			
		} catch (\Exception $e) {
			display_error("Error processing paired transfer: " . $e->getMessage());
		}
		
		$Ajax->activate('doc_tbl');
	}
}
/*----------------------------------------------------------------------------------------------*/
/*-------------------Process Transaction--------------------------------------------------------*/
/*----------------------------------------------------------------------------------------------*/



if ( isset( $_POST['ProcessTransaction'] ) ) {
//20240208 EACH is depreciated.  Should rewrite with foreach
	$k = key($_POST['ProcessTransaction']);
	$v = current($_POST['ProcessTransaction']);	//K is index.  V is "process/..."
	if (isset($k) && isset($v) && isset($_POST['partnerType'][$k])) 
	{
		//check params
		$error = 0;
		if ( ! isset( $_POST["partnerId_$k"] ) ) 
		{
			$Ajax->activate('doc_tbl');
			display_error('missing partnerId');
			$error = true;
		}
	
		if (!$error) {
			$tid = $k;
			//time to gather data about transaction
			//load $tid
		        $bit = new bi_transactions_model();
        		$trz = $bit->get_transaction( $tid );
				//Setting internal so we can refactor further later to use Object rather than Array
        			//$trz = $bit->get_transaction( $tid, true );

			if (empty($trz)) {
				$Ajax->activate('doc_tbl');
				display_error(_('The selected bank transaction could not be loaded.'));
				bank_import_log('error', 'Bank transaction not found', ['transaction_id' => $tid]);
				$error = 1;
			} else {
				//check bank account
				$our_account = fa_get_bank_account_by_number($trz['our_account']);
				if (empty($our_account)) {
					$Ajax->activate('doc_tbl');
					display_error(sprintf(_('Bank account %s is not defined in Bank Accounts.'), $trz['our_account']));
					bank_import_log('warning', 'Bank account not defined', [
						'transaction_id' => $tid,
						'account' => $trz['our_account'],
					]);
					$error = 1;
				}
			}
		}
		if (!$error) {
/*Charges*/
			//get charges
			$chgs = array();
//How are CIDS set in the first place?
			$_cids = array_filter(explode(',', $_POST['cids'][$tid]));
			foreach($_cids as $cid) {
				$chgs[] = get_transaction($cid);
			}
			//display_notification("tid=$tid, cids=`".$_POST['cids'][$tid]."`");
			//display_notification("cids_array=".print_r($_cids,true));
	
		//now sum up
		//now group data from tranzaction
			$amount = $trz['transactionAmount'];
/**
*			$charge = 0;
*			foreach($chgs as $t) 
*			{
*				$charge += $t['transactionAmount'];
*			}
*/
			$charge = $bi_controller->charge = $bi_controller->sumCharges( $tid );
			$bi_controller->set( "charge", $charge );
/*! Charges*/
	
			//display_notification("amount=$amount, charge=$charge");
			//display_notification("partnerType=".$_POST['partnerType'][$k]);
			$pid = "partnerId_" . $k;
			//display_notification( "partner=".$_POST[ $pid ] );
			$partnerId = $_POST[ $pid ];
			$bi_controller->set( "partnerId", $partnerId );
	
				//display_notification( __FILE__ . "::" . __LINE__ );
//These are needed for SP.  The others too???
			$bi_controller->set( "trz", $trz );
			$bi_controller->set( "tid", $tid );
			$bi_controller->set( "our_account", $our_account );
			// REFACTOR COMPLETE (Steps 3-9): Replaced switch statement with TransactionProcessor pattern
			// Delegates to handler classes: SupplierTransactionHandler, CustomerTransactionHandler,
			// QuickEntryTransactionHandler, BankTransferTransactionHandler, ManualSettlementHandler, MatchedTransactionHandler
			// See: handlers/*.php and TransactionProcessor.php
			// Test: tests/unit/Handlers/*HandlerTest.php (70 tests - ALL PASSING)

			// Initialize TransactionProcessor for ProcessTransaction action
			// Auto-discovers and loads all handlers from Handlers/ directory
			$transactionProcessor = new \Ksfraser\FaBankImport\TransactionProcessor();

			try {
				$partnerType = $_POST['partnerType'][$k];
				$collectionIds = implode(',', array_filter(explode(',', $_POST['cids'][$tid] ?? '')));
				
				// Process transaction using appropriate handler
				$result = $transactionProcessor->process(
					$partnerType,
					$trz,              // Database transaction data
					$_POST,            // Form POST data
					$tid,              // Transaction ID
					$collectionIds,    // Charge transaction IDs
					$our_account       // Our bank account
				);
				
				// Display result using TransactionResult's display() method
				$result->display();
				
				// Display transaction links if available
				if ($result->isSuccess() && $result->getTransNo() > 0) {
					$transNo = $result->getTransNo();
					$transType = $result->getTransType();
					
					display_notification("<a target='_blank' href='../../gl/view/gl_trans_view.php?type_id={$transType}&trans_no={$transNo}'>View GL Entry</a>");
					
					// Special handling for customer payments (ST_CUSTPAYMENT = 12)
					if ($transType == 12) {
						display_notification("<a target='_blank' href='../../sales/view/view_receipt.php?type_id={$transType}&trans_no={$transNo}'>View Payment and Associated Invoice</a>");
					}
				}
				
			} catch (\InvalidArgumentException $e) {
				display_error("No handler registered for partner type: {$_POST['partnerType'][$k]}");
			} catch (\Exception $e) {
				display_error("Error processing transaction: " . $e->getMessage());
			}
			// END REFACTOR
			$Ajax->activate('doc_tbl');
		} //end of if !error

	} // end of is set....
} //end of is isset(post[processTranzaction])

/*----------------------------------------------------------------------------------------------*/
/*----------------------------------------------------------------------------------------------*/
/*----------------------------------------------------------------------------------------------*/

/*
// check whether a transaction is ignored
unset($k, $v);
list($k, $v) = each($_POST['IgnoreTrans']);
if (isset($k) && isset($v)) {
		//display_notification( __FILE__ . "::" . __LINE__ );
	updateTrans($_POST['trans_id'][$k], $_POST['charge_id'][$k], TR_MAN_SETTLED);
	$Ajax->activate('doc_tbl');
	display_notification('Manually processed');
}
*/
}
/************************************************************************************************************************/
/**********************************************  GUI  *******************************************************************/
/************************************************************************************************************************/

// TODO REFACTOR STEP 10: Move all HTML rendering below to ProcessStatementsView class
// Should use existing HTML components for clean separation of concerns
// Test: tests/unit/Views/ProcessStatementsViewTest.php

// search button pressed
if (get_post('RefreshInquiry')) {
	$Ajax->activate('doc_tbl');
}

//SC: check whether a customer has been changed, so that we can update branch as well
// as there a user can click on one submit button only, there is no need for multiple check
unset($k, $v);
if (isset($_POST['partnerId'])) {
			//display_notification( __FILE__ . "::" . __LINE__ );
	$k = key($_POST['partnerId']);
	$v = current($_POST['partnerId']);
	if (isset($k) && isset($v)) {
		$Ajax->activate('doc_tbl');
	}
}

//SC: 05.10.2012: whether post['partnerType'] exists, refresh
if (isset($_POST['partnerType'])) {
	$Ajax->activate('doc_tbl');
}


start_form();

div_start('doc_tbl');
$custinv = array();

if (1) {
	//------------------------------------------------------------------------------------------------
	// this is filter table

	require_once(__DIR__ . '/header_table.php');
	$headertable = new ksf_modules_table_filter_by_date();
	$headertable->bank_import_header();

	// Maintain pagination state across form submission
	hidden('current_page', isset($_POST['current_page']) ? (int)$_POST['current_page'] : 1);
	hidden('page_size', isset($_POST['page_size']) ? (int)$_POST['page_size'] : 10);

	//if (!@$_GET['popup'])
	//	end_form();


/*************************************************************************************************************/
/***********************************  Transactions  **********************************************************/
/*************************************************************************************************************/
	//------------------------------------------------------------------------------------------------
	// this is data display table
	$trzs = array();

	// Load vendor list from singleton manager (session-cached)
	if (!class_exists('\KsfBankImport\VendorListManager')) {
		require_once(__DIR__ . '/VendorListManager.php');
	}
	$vendor_list = \KsfBankImport\VendorListManager::getInstance()->getVendorList();

	error_reporting(E_ALL);

	require_once(__DIR__ . '/class.bi_transactions.php');
	$bit = new bi_transactions_model();

/*20260406 (ported from prod-bank-import-2025) */
	// Initialize pagination parameters
	// Handle button-based navigation with instance detection (1=top, 2=bottom)
	$current_page = isset($_POST['current_page']) ? (int)$_POST['current_page'] : 1;
	$detected_instance = null;

	// Check which pagination instance was submitted
	for ($i = 1; $i <= 2; $i++) {
		if (isset($_POST['page_nav_action_' . $i])) {
			$detected_instance = $i;
			break;
		}
	}

	// Process pagination if an action was submitted
	if ($detected_instance !== null) {
		$action = $_POST['page_nav_action_' . $detected_instance];
		$last_page = isset($_POST['current_page_display_' . $detected_instance]) ? (int)$_POST['current_page_display_' . $detected_instance] : 1;

		if ($action === 'previous' && $last_page > 1) {
			$current_page = $last_page - 1;
		} elseif ($action === 'next') {
			$current_page = $last_page + 1;
		} elseif ($action === 'go') {
			// For 'go' action, use user-entered page number
			$goto_field = 'goto_page_' . $detected_instance;
			if (isset($_POST[$goto_field]) && !empty($_POST[$goto_field])) {
				$goto_page = (int)$_POST[$goto_field];
				$current_page = max(1, min($goto_page, 999)); // Ensure valid page number
			} else {
				$current_page = $last_page;
			}
		} else {
			$current_page = $last_page;
		}
	}

	// Ensure current_page is always valid (minimum 1)
	$current_page = max(1, $current_page);
	$_POST['current_page'] = $current_page;

	$page_size = isset($_POST['page_size']) && (int)$_POST['page_size'] > 0 ? (int)$_POST['page_size'] : 10;
	$_POST['page_size'] = $page_size;
	$offset = ($current_page - 1) * $page_size;
	$limit_page = $page_size;
/* */

	// Get transactions with pagination
	if( $_POST['statusFilter'] == 0 OR $_POST['statusFilter'] == 1 )
	{
		$result = $bit->get_transactions( $_POST['statusFilter'], null, null, null, null, null, null, $offset, $limit_page );
	}
	else
	{
		$result = $bit->get_transactions( null, null, null, null, null, null, null, $offset, $limit_page );
	}

	// Extract transactions and pagination metadata from result
	$trzs = $result->transactions;
	$pagination = array(
		'total_count' => $result->total_count,
		'current_page' => $result->current_page,
		'total_pages' => $result->total_pages,
		'page_size' => $limit_page,
		'limit' => $limit_page,
		'offset' => $result->offset
	);

	// Render using ProcessStatementsView (filter + top pagination + transactions + bottom pagination)
	$view = new \Ksfraser\FaBankImport\Views\ProcessStatementsView($trzs, $optypes, $vendor_list);
	$view->setPaginationData($pagination);
	echo $view->render();
/*************************************************************************************************************/
}

div_end();
end_form();

// End page
end_page(@$_GET['popup'], false, false);
?>
