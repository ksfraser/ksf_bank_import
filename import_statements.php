<?php
/**********************************************************************
    Copyright (C) FrontAccounting, LLC.
	Released under the terms of the GNU General Public License, GPL, 
	as published by the Free Software Foundation, either version 3 
	of the License, or (at your option) any later version.
    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  
    See the License here <http://www.gnu.org/licenses/gpl-3.0.html>.
***********************************************************************/
$page_security = 'SA_BANKACCOUNT';
$path_to_root = "../..";
include($path_to_root . "/includes/session.inc");

include_once($path_to_root . "/includes/date_functions.inc");
include_once($path_to_root . "/includes/ui.inc");

include_once($path_to_root . "/modules/bank_import/includes/banking.php");
include_once($path_to_root . "/modules/bank_import/includes/parsers.inc");
require_once __DIR__ . '/includes/qfx_parser.php';
require_once __DIR__ . '/includes/logging.inc';
require_once __DIR__ . '/includes/module_menu.inc';
require_once __DIR__ . '/src/Ksfraser/FaBankImport/Support/ExceptionDisplayNotifier.php';

// Record uncaught fatals through the shared logger so the UI is not the log.
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $context = array(
            'type' => $error['type'],
            'file' => $error['file'],
            'line' => $error['line'],
        );
        bank_import_log('critical', $error['message'], $context);
    }
});

// Mantis #2708: File upload management - Refactored (Phase 2)
require_once __DIR__ . '/vendor/autoload.php';
use Ksfraser\FaBankImport\Service\FileUploadService;
use Ksfraser\FaBankImport\ValueObject\FileInfo;

//TODO Migrate to use HTML classes

page(_($help_context = "Import Bank Statement"));

bank_import_render_module_menu(__DIR__);

function import_statements() {
    start_table(TABLESTYLE);
    start_row();
    echo "<td width=100%><pre>\n";

    echo '<pre>';
/** 20250716 add in capability to import multiple files at once **/
    if (empty($_SESSION['multistatements'])) {
        display_error(_('There are no parsed statements to import. Upload a statement file first.'));
        echo '</pre>';
        echo "</pre></td>";
        end_row();
        start_row();
        echo '<td>';
        submit_center_first('goback', 'Go back');
        echo '</td>';
        end_row();
        end_table(1);
        hidden('parser', isset($_POST['parser']) ? $_POST['parser'] : '');
        return;
    }

    $multistatements = unserialize($_SESSION['multistatements']);
    if (!is_array($multistatements)) {
        display_error(_('The parsed statement session data is invalid. Upload the file again.'));
        echo '</pre>';
        echo "</pre></td>";
        end_row();
        start_row();
        echo '<td>';
        submit_center_first('goback', 'Go back');
        echo '</td>';
        end_row();
        end_table(1);
        hidden('parser', isset($_POST['parser']) ? $_POST['parser'] : '');
        return;
    }

    // Mantis #2708: Get uploaded file IDs from session
    $uploaded_file_ids = isset($_SESSION['uploaded_file_ids']) ? $_SESSION['uploaded_file_ids'] : array();

	foreach( $multistatements as $file_index => $statements )
	{
	    // Get file ID for this set of statements
	    $file_id = isset($uploaded_file_ids[$file_index]) ? $uploaded_file_ids[$file_index] : null;

	    if (!is_array($statements)) {
	        display_error(sprintf(_('Statement group %s is invalid and was skipped.'), (string) $file_index));
	        continue;
	    }

	    foreach($statements as $id => $smt) {
		echo "importing statement " . htmlspecialchars((string) $smt->statementId) . " ...";
		try {
			echo importStatement($smt, $file_id);  // Pass file_id
		} catch (\Throwable $e) {
			display_error(sprintf(_('Statement %s could not be imported: %s'), (string) $smt->statementId, $e->getMessage()));
			bank_import_log('error', 'Statement import failed', array(
				'statement_id' => $smt->statementId,
				'file_id' => $file_id,
				'error' => $e->getMessage(),
			));
		}
		echo "\n";
	    }
	}
    echo '</pre>';
    echo "</pre></td>";
    end_row();
    start_row();
    echo '<td>';
	submit_center_first('goback', 'Go back');
    echo '</td>';
    end_row();
    end_table(1);
    hidden('parser', isset($_POST['parser']) ? $_POST['parser'] : '');
}

/**//*******************************************************
* Import the statements
*
* @param array statements
* @param int|null file_id Optional uploaded file ID to link
* @return string summary of import (errors, imports, updates)
*************************************************************/
function importStatement($smt, $file_id = null) 
{
	$message = '';
/** Moving to namespaces **/
	require_once(  './class.bi_statements.php' );
	$bis = new bi_statements_model();
/*
	$bis = new BiStatements();
**/
	$bis->set( "bank", $smt->bank );
	$bis->set( "statementId", $smt->statementId );
	$exists = $bis->statement_exists();
	$bis->obj2obj( $smt );

	if( ! $exists )
	{
		$sql = $bis->hand_insert_sql();
		$res = db_query($sql, "could not insert statement");
		if ($res === false) {
			throw new \RuntimeException(sprintf(_('Could not insert statement %s.'), (string) $smt->statementId));
		}
		$smt_id = db_insert_id();
		$bis->set( "id", $smt_id );
    		$message .= "new, imported";
	} else 
	{
		$bis->update_statement();
		display_notification( sprintf(_('Updated statement %s.'), (string) $smt->statementId) );
    		$message .= "existing, updated";
	}
	$smt_id = $bis->get( "id" );
/* */
	
	// Mantis #2708: Link uploaded file to statement (Phase 2 refactored)
	if ($file_id !== null) {
		try {
			$uploadService = FileUploadService::create();
			$uploadService->linkToStatements($file_id, array($smt_id));
		} catch (\Throwable $e) {
			display_error("Failed to link file to statement: " . $e->getMessage());
		}
	}
	
	$newinserted=0;
	$dupecount=0;
	$dupeupdated=0;
/** Moving to Namespaces **/
	require_once( 'class.bi_transactions.php' );
/**/
	$transactions = isset($smt->transactions) && is_array($smt->transactions) ? $smt->transactions : array();

	foreach($transactions as $id => $t) 
	{
		set_time_limit( 0 );	//Don't time out in php.  Apache might still kill us...
		try {
			$bit = new bi_transactions_model();
		} catch (\Throwable $e) {
			display_error(sprintf(_('Could not prepare transaction %s: %s'), (string) $id, $e->getMessage()));
			bank_import_log('error', 'Transaction init failed', array(
				'statement_id' => $smt->statementId,
				'transaction_index' => $id,
				'error' => $e->getMessage(),
			));
			continue;
		}

		try {
			$bit->trz2obj( $t );
			$bit->set( "smt_id", $smt_id );
			$dupe = $bit->trans_exists();
			if( $dupe )
			{
				$dupecount++;
			}
			else
			{
				$sql = $bit->hand_insert_sql();
				$res = db_query($sql, "could not insert transaction");
				if ($res === false) {
					display_error(sprintf(_('Could not insert one transaction for statement %s.'), (string) $smt->statementId));
					bank_import_log('error', 'Transaction insert failed', array(
						'statement_id' => $smt->statementId,
						'transaction_index' => $id,
						'error' => db_error(),
					));
					continue;
				}
				db_insert_id();
				$newinserted++;
			}
		} catch (\Throwable $e) {
			display_error(sprintf(_('Could not import transaction %s: %s'), (string) $id, $e->getMessage()));
			bank_import_log('error', 'Transaction import failed', array(
				'statement_id' => $smt->statementId,
				'transaction_index' => $id,
				'error' => $e->getMessage(),
			));
		}
	}	//foreach statement
	$message .= ' ' . count($transactions) . ' transactions';
	display_notification(sprintf(
		_('Statement %1$s: %2$d transaction(s); %3$d inserted; %4$d duplicate(s); %5$d updated duplicate(s).'),
		(string) $smt->statementId,
		count($transactions),
		$newinserted,
		$dupecount,
		$dupeupdated
	));
	return $message;
/* */
}	//import_statement fc

//Initial draft of a CLASS to replace the body of this function
//is in Ksfraser\FaBankImport\Views\ImportUploadForm
//TODO migrate to use the class.
function do_upload_form() {
    $parsers = array();
    $_parsers = getParsers();
    foreach($_parsers as $pid => $pdata) {
	$parsers[$pid] = $pdata['name'];
    }


    div_start('doc_tbl');
    start_table(TABLESTYLE);
    $th = array(_("Select File(s) and type"), '');
    table_header($th);

    label_row(_("Format:"), array_selector('parser', null, $parsers, array('select_submit' => true)));
    $parserId = isset($_POST['parser']) ? (string) $_POST['parser'] : '';
    $parserFields = isset($_parsers[$parserId]['select']) ? $_parsers[$parserId]['select'] : array();
    foreach($parserFields as $param => $label) {

	switch($param) {
	    case 'bank_account':
		render_bank_account_field($label, 'bank_account', $parserId);
	    break;

	}
    }
    label_row(_("Files"), "<input type='file' name='files[]' multiple />");


    start_row();
    label_cell('Upload', "class='label'");
    submit_cells('upload', _("Upload"));
    end_row();

	end_table(1);
	div_end();
}

/**
 * Render the bank-account picker row for the selected parser.
 *
 * Parsers that can read the account from the statement itself (QFX/OFX)
 * declare 'bank_account' as optional. Their picker gets an explicit empty
 * entry so an upload can proceed without a selection; required parsers keep
 * FA's standard, unmodified picker.
 *
 * @param string $label    Row label.
 * @param string $name     Field name.
 * @param string $parserId Parser key from getParsers().
 * @return void
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
function render_bank_account_field($label, $name, $parserId)
{
    if (parser_field_is_required($parserId, $name)) {
	bank_accounts_list_row($label, $name, $selected_id=null, $submit_on_change=false);
	return;
    }

    echo "<tr><td class='label'>" . $label . ' (' . _("optional") . ")</td>\n";
    echo "<td>" . bank_accounts_list($name, null, false, _("— use the account in the file —")) . "</td></tr>\n";
}


function parse_uploaded_files() {
    $parserId = isset($_POST['parser']) ? (string) $_POST['parser'] : '';
    $selectedBankAccountId = isset($_POST['bank_account']) ? (int) $_POST['bank_account'] : 0;

    if ($selectedBankAccountId <= 0 && parser_field_is_required($parserId, 'bank_account')) {
	display_error(_("Select the FrontAccounting bank account this statement belongs to."));
	return;
    }

    start_table(TABLESTYLE);
    start_row();
    

    echo "<td width=100%><pre>\n";

    // Mantis #2708: Initialize file upload service (Phase 2 refactored)
    try {
        $uploadService = FileUploadService::create();
    } catch (\Throwable $e) {
        display_error(_('The upload service is unavailable. See the bank import log for details.'));
        bank_import_log('error', 'Upload service init failed', array('error' => $e->getMessage()));
        return;
    }
    $uploaded_file_ids = [];
    $has_blocked_duplicates = false;  // Track if any files were blocked

    // initialize parser class
    $parserClass = $_POST['parser'] . '_parser';
    if (!class_exists($parserClass)) {
        display_error(sprintf(_('The selected parser "%s" is unavailable.'), (string) $_POST['parser']));
        bank_import_log('warning', 'Parser class not found', array('parser' => $_POST['parser'], 'class' => $parserClass));
        return;
    }
    $parser = new $parserClass;

    //prepare static data for parser
    $static_data = array();
    $_parsers = getParsers();
    $parserFields = isset($_parsers[$parserId]['select']) ? $_parsers[$parserId]['select'] : array();
    foreach($parserFields as $param => $label) {
	switch($param) {
	    case 'bank_account':
		if ($selectedBankAccountId <= 0) {
		    // Optional and left blank: the parser reads the account
		    // from the statement itself.
		    break;
		}
		//get bank account data
		$bank_account = get_bank_account($selectedBankAccountId);
		if (!is_array($bank_account)) {
		    display_error(_("The selected bank account could not be loaded."));
		    break;
		}
    //display_notification( __FILE__ . "::" . __LINE__ . "::" . "Bank Account Details from get_bank_account for Bank passed in from form::" .  print_r( $bank_account, true ) );
		$static_data['account'] = $bank_account['bank_account_number'];
		$static_data['account_number'] = $bank_account['bank_account_number'];
		$static_data['currency'] = $bank_account['bank_curr_code'];
		$static_data['account_code'] = $bank_account['account_code'];
		
		// Convert numeric account_type to string expected by parser
		// FA stores: 0 = Bank Account, 1 = Petty Cash, 2 = Credit Card
		// Parser expects: "CHECKING", "SAVINGS", "CREDIT", etc.
		$account_type_numeric = $bank_account['account_type'];
		if ($account_type_numeric == 2) {
		    $static_data['account_type'] = "CREDIT";  // Credit card
		} elseif ($account_type_numeric == 1) {
		    $static_data['account_type'] = "CHECKING";  // Petty cash treated as checking
		} else {
		    $static_data['account_type'] = "CHECKING";  // Default bank account
		}
		$static_data['account_name'] = $bank_account['bank_account_name'];
		$static_data['bank_charge_act'] = $bank_account['bank_charge_act'];
		//$static_data['raw'] = $bank_account;
	    break;
	}
    }

    $fileNames = isset($_FILES['files']['name']) && is_array($_FILES['files']['name'])
        ? $_FILES['files']['name']
        : array();

    bank_import_log('debug', 'Parsing uploaded files', array(
        'parser' => $_POST['parser'],
        'files' => count($fileNames),
        'php_version' => phpversion(),
    ));

    $smt_ok = 0;
    $trz_ok = 0;
    $smt_err = 0;
    $trz_err = 0;
	$multistatements = array();

    foreach($fileNames as $id=>$fname) {
    	// Mantis #2708: Save uploaded file (Phase 2 refactored)
    	$bank_account_id = $selectedBankAccountId > 0 ? $selectedBankAccountId : null;
    	$file_info_array = array(
    	    'name' => $_FILES['files']['name'][$id],
    	    'type' => $_FILES['files']['type'][$id],
    	    'tmp_name' => $_FILES['files']['tmp_name'][$id],
    	    'size' => $_FILES['files']['size'][$id],
    	    'error' => $_FILES['files']['error'][$id]
    	);
    	
    	// Check if user is forcing upload of this file (bypass duplicate check)
    	$force_upload = isset($_POST['force_upload_' . $id]) && $_POST['force_upload_' . $id] == '1';
    	
    	try {
    	    // Create FileInfo from upload
    	    $fileInfo = FileInfo::fromUpload($file_info_array);
    	    
    	    // Upload using new service
    	    $result = $uploadService->upload(
    	        $fileInfo,
    	        $_POST['parser'],
    	        $bank_account_id,
    	        $force_upload,
    	        "Uploaded from import_statements.php"
    	    );
    	    
    	    if ($result->isSuccess()) {
    	        // New file saved or reused
    	        $file_id = $result->getFileId();
    	        $uploaded_file_ids[$id] = $file_id;
    	        
    	        if ($result->isReused()) {
    	            display_notification("Duplicate file detected! Reusing existing file ID: $file_id (saving disk space)");
    	        } elseif ($force_upload) {
    	            display_notification("File saved with ID: $file_id (forced upload, duplicate check bypassed)");
    	        } else {
    	            display_notification("File saved with ID: $file_id");
    	        }
    	    } elseif ($result->isDuplicate()) {
    	        // Duplicate detected - warn or block
    	        if ($result->allowForce()) {
    	            // Warn mode - show message and allow force
    	            display_warning($result->getMessage());
    	            display_warning("To upload anyway, check the 'Force Upload' box and try again.");
    	            $smt_err++;
    	            continue;
    	        } else {
    	            // Block mode - hard reject
    	            display_error("BLOCKED: " . $result->getMessage());
    	            $has_blocked_duplicates = true;
    	            $smt_err++;
    	            continue;
    	        }
    	    } else {
    	        // Upload failed
    	        display_error("Upload failed: " . $result->getMessage());
    	        $smt_err++;
    	        continue;
    	    }
    	    
	    } catch (\Throwable $e) {
    	    display_error(sprintf(_('Failed to upload file "%s": %s'), $fname, $e->getMessage()));
    	    bank_import_log('error', 'File upload failed', array(
    	    	'file' => $fname,
    	    	'error' => $e->getMessage(),
    	    ));
    	    $smt_err++;
    	    continue;
    	}
    	
    	$content = file_get_contents($_FILES['files']['tmp_name'][$id]);
    	if ($content === false) {
    		display_error(sprintf(_('Could not read the uploaded file "%s".'), $fname));
    		$smt_err++;
    		continue;
    	}

	$bom = pack('CCC', 0xEF, 0xBB, 0xBF);
        if (strncmp($content, $bom, 3) === 0) {
            $content = substr($content, 3);
        }

        bank_import_log('debug', 'Calling parser', array(
            'file' => $fname,
            'parser' => get_class($parser),
            'bytes' => strlen($content),
        ));

        try {
            $statements = $parser->parse($content, $static_data, $debug=true);
            if (!is_array($statements)) {
                throw new \RuntimeException(_('The parser returned an invalid result.'));
            }
            bank_import_log('debug', 'Parser completed', array(
                'file' => $fname,
                'statements' => count($statements),
            ));
		} catch (\Throwable $e) {
            display_error(sprintf(_('Could not parse "%s": %s'), $fname, $e->getMessage()));
            bank_import_log('error', 'Statement parse failed', array(
                'file' => $fname,
                'parser' => get_class($parser),
                'error' => $e->getMessage(),
                'file_line' => $e->getFile() . ':' . $e->getLine(),
            ));
            $smt_err++;
            $statements = array();  // Empty array to avoid further errors
        }

	foreach ($statements as $smt) {
	    echo "statement: {$smt->statementId}:";
	    if ($smt->validate($debug = false)) {
		    $smt_ok ++;
		    $trz_cnt = count($smt->transactions);
		    $trz_ok += $trz_cnt;
		    echo " is valid, $trz_cnt transactions\n";
	    } else {
		    echo " is invalid!!!!!!!!!\n";
		    $smt->validate($debug=true);
		    $smt_err ++;
	    }
	}

    	echo "======================================\n";
    	echo "Valid statements   : $smt_ok\n";
    	echo "Invalid statements : $smt_err\n";
    	echo "Total transactions : $trz_ok\n";
	$multistatements[] = $statements;
    }
    echo "</pre></td>";
    end_row();
    
    // Show duplicate warnings if in 'warn' mode
    if (!empty($_SESSION['duplicate_warnings'])) {
        start_row();
        echo '<td>';
        echo '<div style="background-color: #fff3cd; border: 1px solid #ffc107; padding: 15px; margin: 10px 0;">';
        echo '<h3 style="color: #856404; margin-top: 0;">⚠️ Duplicate Files Detected</h3>';
        echo '<p>The following files appear to be duplicates (same filename, size, and content):</p>';
        echo '<form method="post" enctype="multipart/form-data">';
        
        foreach ($_SESSION['duplicate_warnings'] as $dup) {
            echo '<div style="margin: 10px 0; padding: 10px; background: white; border-left: 4px solid #ffc107;">';
            echo '<strong>' . htmlspecialchars($dup['filename']) . '</strong><br>';
            echo 'Size: ' . number_format($dup['size'] / 1024, 2) . ' KB<br>';
            echo 'Previously uploaded: ' . $dup['upload_date'] . ' by ' . htmlspecialchars($dup['upload_user']) . '<br>';
            echo 'Existing file ID: ' . $dup['existing_id'] . '<br>';
            echo '<input type="hidden" name="force_upload_' . $dup['file_index'] . '" value="1">';
            echo '<input type="hidden" name="files_data_' . $dup['file_index'] . '" value="' . htmlspecialchars(json_encode($dup['file_data'])) . '">';
            echo '</div>';
        }
        
        echo '<p><strong>What would you like to do?</strong></p>';
        echo '<input type="hidden" name="parser" value="' . htmlspecialchars($_POST['parser']) . '">';
        if (isset($_POST['bank_account'])) {
            echo '<input type="hidden" name="bank_account" value="' . htmlspecialchars($_POST['bank_account']) . '">';
        }
        echo '<button type="submit" name="force_reupload" style="background-color: #dc3545; color: white; padding: 10px 20px; border: none; cursor: pointer; margin-right: 10px;">Force Upload & Process Anyway</button>';
        echo '<button type="submit" name="cancel_duplicates" style="background-color: #6c757d; color: white; padding: 10px 20px; border: none; cursor: pointer;">Cancel - Do Not Upload</button>';
        echo '</form>';
        echo '</div>';
        echo '</td>';
        end_row();
        
        // Don't show import button when there are warnings to resolve
        unset($_SESSION['duplicate_warnings']);
        return;  // Stop here, wait for user decision
    }
    
    start_row();
    echo '<td>';
	submit_center_first('goback', 'Go back');
	if ($smt_err == 0 && !$has_blocked_duplicates)
	    submit_center_last('import', 'Import');

    echo '</td>';
    end_row();
    
    end_table(1);
    hidden('parser', $_POST['parser']);
    if ($smt_err == 0) {
	$_SESSION['statements'] = serialize($statements);
	$_SESSION['multistatements'] = serialize($multistatements);
	// Mantis #2708: Store uploaded file IDs for linking to statements
	$_SESSION['uploaded_file_ids'] = $uploaded_file_ids;
    }
}







// select changed
if (get_post('_parser_update')) {
	$Ajax->activate('doc_tbl');
}

start_form(true);

if (empty($_POST['upload']) && empty($_POST['import'])) {
    do_upload_form();
}


//if upload is hit, parse the files and store result in session
if (@$_POST['upload'] && ($_FILES['files']['error'][0] == 0)) {
    parse_uploaded_files();
}

//if import is hit, perform the import
if (@$_POST['import']) {
    import_statements();
}


end_form(2);

end_page();
?>
