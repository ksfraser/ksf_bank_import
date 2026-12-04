<?php

namespace Ksfraser\FaBankImport;

use Ksfraser\FaBankImport\Transaction;
use Ksfraser\FaBankImport\Models\BankAccountDetailsProviderInterface;
use Ksfraser\FaBankImport\Views\AddCustomerButton;

/**
 * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001

 */
class CustomerTransaction extends Transaction
{
	/** * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
*/
	function __construct( array $trz, BankAccountDetailsProviderInterface $bankAccountProvider = null )
	{
		parent::__construct( $trz, $bankAccountProvider );
		$this->oplabel = "Customer Payment";
	}
	/** * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
*/
	function displayPartner()
	{
	}
	/** * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-005, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
*/
	function selectAndDisplayButton()
	{
		$b = new AddCustomerButton( $this->id );
		$b->toHtml();
	}
}
