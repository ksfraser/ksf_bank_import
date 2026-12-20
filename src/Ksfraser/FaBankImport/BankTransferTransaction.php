<?php

namespace Ksfraser\FaBankImport;

use Ksfraser\FaBankImport\Views\AddNoButton;

use Ksfraser\FaBankImport\Transaction;
use Ksfraser\FaBankImport\Models\BankAccountDetailsProviderInterface;

/**
 * @BABOK FR-PROC-004, FR-PROC-013 | BR-PROC-001 | UAT-PROC-001
 */

/**
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
 */

class BankTransferTransaction extends Transaction
{
	/**
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
	 */
	function __construct( array $trz, BankAccountDetailsProviderInterface $bankAccountProvider = null )
	{
		parent::__construct( $trz, $bankAccountProvider );
		$this->oplabel = "Bank Transfer";
	}
	/**
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
	 */
	function displayPartner()
	{
	}
	/**
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
	 */
	function selectAndDisplayButton()
	{
		$b = new AddNoButton( $this->id );
		$b->toHtml();
	}
}
/**
 * @BABOK FR-PROC-008 | BR-PROC-002 | UAT-PROC-008
 */
