<?php
// @BABOK RTM: FR-009 / IR-001 / ARCH-008 (domain layer)
/** @BABOK RTM: ARCH-009 / BR-009 / FR-009*/

namespace Ksfraser\FaBankImport\Views;

/*
use Ksfraser\HTML\HTML_LABEL_ROW;
use Ksfraser\HTML\HTML_ROW_LABELDecorator;
require_once( __DIR__ . "/HTML/HTML_ROW_LABELDecorator.php" );
*/


/**//***********************


* Class to return the list of parsers
*
* @todo alter parsers so that they register with this class so we don't have to hardcode the list
*
* @since 20250716
*/
/**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
class Parsers
{
    /**
     * Self-registered parsers (FUT-008). Parsers/modules can register
     * themselves via registerParser() instead of editing this hardcoded list.
     *
     * @var array<string,array>
     */
    private static $registeredParsers = [];

    /**
     * Register a parser so it appears in getParsers() without editing this file.
     *
     * @param string $id Parser identifier
     * @param array $config Parser config (name, select, optional)
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function registerParser(string $id, array $config): void
    {
        self::$registeredParsers[$id] = $config;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function getParsers():array
    {
        //TODO: Refactor to use namespaces and the FaBankImport directory
        global $path_to_root;
        include_once($path_to_root . "/modules/bank_import/includes/parser.php");
        /*
        include_once($path_to_root . "/modules/bank_import/includes/mt940_parser.php");
        include_once($path_to_root . "/modules/bank_import/includes/ro_brd_mt940_parser.php");
        include_once($path_to_root . "/modules/bank_import/includes/ro_bcr_csv_parser.php");
        include_once($path_to_root . "/modules/bank_import/includes/ro_ing_csv_parser.php");
        */
        include_once($path_to_root . "/modules/bank_import/includes/ro_wmmc_csv_parser.php");
        include_once($path_to_root . "/modules/bank_import/includes/ro_manulife_csv_parser.php");
        include_once($path_to_root . "/modules/bank_import/includes/ro_rbc_csv_parser.php");
        include_once($path_to_root . "/modules/bank_import/includes/qfx_parser.php");
        
        $parsers = array(
		        //'ro_brd_mt940' => array('name' => 'BRD-RO, MT940 format'),
		        //'ro_bcr_csv' => array('name' => 'BCR-RO, CSV format'),
		        //'ro_ing_csv' => array('name' => 'ING-RO, CSV format', 'select' => array('bank_account' => 'Select bank account')),
		        'QFX' => array(
		            'name' => 'QFX/OFX/Quickbooks (QBO) format',
		            'select' => array('bank_account' => 'Select bank account'),
		            'optional' => array('bank_account'),
		        ),
		        'ro_wmmc_csv' => array('name' => 'WMMC, CSV format', 'select' => array('bank_account' => 'Select bank account')),
		        'ro_manulife_csv' => array(
		            'name' => 'Manulife Bank, CSV format',
		            'select' => array('bank_account' => 'Select bank account'),
		            'optional' => array('bank_account'),
		        ),
		        'ro_rbc_csv' => array(
		            'name' => 'RBC Royal Bank, CSV format',
		            'select' => array('bank_account' => 'Select bank account'),
		            'optional' => array('bank_account'),
		        ),
	        );

        // Merge self-registered parsers (registered parsers override hardcoded ones)
        foreach (self::$registeredParsers as $id => $config) {
            $parsers[$id] = $config;
        }

        return $parsers;
	}
	/**//**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
	* Take array from getParsers and reformat!
	*
	* @since 20250716
	* @param array
	* @return array
	*/
	public static function getParserArray( $_parsers ):array
	{
    		$parsers = array();
		if( null === $_parsers )
		{
    			$_parsers = self::getParsers();
		}
    		foreach($_parsers as $pid => $pdata) {
        		$parsers[$pid] = $pdata['name'];
    		}
		return $parsers;
	}
}



/**
*class AddVendorButton
*{
*        protected $HTML_LABEL_ROW;
*        function __construct( int $index )
*        {
*                $data = submit( "AddVendor[$index]", _("AddVendor"), false, '', 'default' );
*                $label =  "Add Vendor" ;
*                $this->HTML_LABEL_ROW = new HTML_ROW_LABELDecorator(  $data, $label );
*                //label_row("Add Vendor", submit("AddVendor[$this->id]",_("AddVendor"),false, '', 'default'));
*        }
*        function toHTML()
*        {
*                $this->HTML_LABEL_ROW->toHTML();
*        }
*}
** @BABOK FR-IMP-001 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-001 | BR-IMP-001 | UAT-IMP-001
*/

/**//********************************************
* Class to display the upload form
*
* @todo refactor to use our HTML display classes
*
* @since 20250716
*
*/
class ImportUploadForm
{
	/** * @BABOK FR-IMP-001 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-001 | BR-IMP-001 | UAT-IMP-001
*/
	public static function getImportUploadForm()
	{
    		div_start('doc_tbl');
    		start_table(TABLESTYLE);
    		$th = array(_("Select File(s) and type"), '');
    		table_header($th);

    		$_parsers = Parsers::getParsers();
		$parsers = Parsers::getParserArray( $_parsers );
    		label_row(_("Format:"), array_selector('parser', null, $parsers, array('select_submit' => true)));
    		$parserId = isset($_POST['parser']) ? (string) $_POST['parser'] : '';
    		$parserFields = isset($_parsers[$parserId]['select']) ? $_parsers[$parserId]['select'] : array();
    		foreach($parserFields as $param => $label) 
		{

        		switch($param) 
			{
            			case 'bank_account':
                			if (in_array($param, isset($_parsers[$parserId]['optional']) ? $_parsers[$parserId]['optional'] : array(), true)) {
                				echo "<tr><td class='label'>" . $label . ' (' . _("optional") . ")</td>\n";
                				echo "<td>" . bank_accounts_list($param, null, false, _("— use the account in the file —")) . "</td></tr>\n";
                			} else {
                				bank_accounts_list_row($label, $param, $selected_id=null, $submit_on_change=false);
                			}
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
}

?>
