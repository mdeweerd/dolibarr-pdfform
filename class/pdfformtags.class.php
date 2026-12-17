<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file        class/pdfformtags.class.php
 * \ingroup     pdfform
 * \brief       Dictionary of the Dolibarr substitution tags, by
 *              category (FR-8 of docs/SPECIFICATION.md).
 *
 *              GENERATED FILE - do not edit: regenerate it with
 *              tools/pdfform_check/gen_tag_dictionary.py after a bump
 *              of the pinned analysis ref (DOLIBARR_REF). The
 *              generator reads the Dolibarr sources and writes this
 *              file byte-identically for the same sources.
 *
 *              Origin: Dolibarr branch 24.0 (commit da393614c56b30df2361fc76bd127394ce74ab43), htdocs/core/lib/functions.lib.php (getCommonSubstitutionArray()), htdocs/compta/facture/class/facture.class.php (recurring invoice tags).
 */

/**
 * Dictionary of the Dolibarr substitution tags, grouped by category.
 *
 * The tags are the substitution keys getCommonSubstitutionArray() of
 * the core knows, plus the recurring-invoice keys of the Facture
 * class, on the pinned analysis ref. A tag can appear in several
 * categories: the core resolves it in each of them.
 */
final class PdfFormTags
{
	/** Dolibarr ref the dictionary was extracted from. */
	const SOURCE_REF = 'da393614c56b30df2361fc76bd127394ce74ab43';

	/**
	 * Categories of the dictionary: category key, sorted tag list.
	 *
	 * @var array<string, list<string>>
	 */
	private const CATEGORIES = [
		'agenda' => [
			'__EVENT_DATE_TZUSER__',
			'__EVENT_DATE__',
			'__EVENT_DESCRIPTION__',
			'__EVENT_LABEL__',
			'__EVENT_TIME_TZUSER__',
			'__EVENT_TIME__',
			'__EVENT_TYPE__',
		],
		'attendee' => [
			'__ATTENDEE_FIRSTNAME__',
			'__ATTENDEE_FULLNAME__',
			'__ATTENDEE_LASTNAME__',
		],
		'contract' => [
			'__CONTRACT_HIGHEST_PLANNED_START_DATETIME__',
			'__CONTRACT_HIGHEST_PLANNED_START_DATE_RFC__',
			'__CONTRACT_HIGHEST_PLANNED_START_DATE__',
			'__CONTRACT_LOWEST_EXPIRATION_DATETIME__',
			'__CONTRACT_LOWEST_EXPIRATION_DATE_RFC__',
			'__CONTRACT_LOWEST_EXPIRATION_DATE__',
			'__DIRECTDOWNLOAD_URL_CONTRACT__',
			'__ONLINE_SIGN_URL__',
			'__URL_CONTRACT__',
		],
		'date' => [
			'__DAY_TEXT_MIN__',
			'__DAY_TEXT_SHORT__',
			'__DAY_TEXT__',
			'__DAY__',
			'__MONTH_TEXT_MIN__',
			'__MONTH_TEXT_SHORT__',
			'__MONTH_TEXT__',
			'__MONTH__',
			'__NEXT_DAY__',
			'__NEXT_MONTH_TEXT_MIN__',
			'__NEXT_MONTH_TEXT_SHORT__',
			'__NEXT_MONTH_TEXT__',
			'__NEXT_MONTH__',
			'__NEXT_YEAR__',
			'__NOW_TMS_YMD__',
			'__NOW_TMS__',
			'__PREVIOUS_DAY__',
			'__PREVIOUS_MONTH_TEXT_MIN__',
			'__PREVIOUS_MONTH_TEXT_SHORT__',
			'__PREVIOUS_MONTH_TEXT__',
			'__PREVIOUS_MONTH__',
			'__PREVIOUS_YEAR__',
			'__YEAR_NEXT_MONTH__',
			'__YEAR_PREVIOUS_MONTH__',
			'__YEAR__',
		],
		'holiday' => [
			'__HOLIDAY_ARRAY_PER_EMPLOYEE_FOR_PERIOD__',
		],
		'intervention' => [
			'__DIRECTDOWNLOAD_URL_FICHINTER__',
			'__ONLINE_SIGN_FICHINTER_URL__',
			'__URL_FICHINTER__',
		],
		'invoice' => [
			'__DIRECTDOWNLOAD_URL_INVOICE__',
			'__INVOICE_COUNTER_CURRENT__',
			'__INVOICE_COUNTER_MAX__',
			'__INVOICE_DATE_NEXT_INVOICE_AFTER_GEN__',
			'__INVOICE_DATE_NEXT_INVOICE_BEFORE_GEN__',
			'__INVOICE_MONTH_TEXT__',
			'__INVOICE_MONTH__',
			'__INVOICE_NEXT_MONTH_TEXT__',
			'__INVOICE_NEXT_MONTH__',
			'__INVOICE_NEXT_YEAR__',
			'__INVOICE_PREVIOUS_DATE_NEXT_INVOICE_AFTER_GEN__',
			'__INVOICE_PREVIOUS_MONTH_TEXT__',
			'__INVOICE_PREVIOUS_MONTH__',
			'__INVOICE_PREVIOUS_YEAR__',
			'__INVOICE_SITUATION_NUMBER__',
			'__INVOICE_YEAR__',
			'__PAYMENT_STRUCTURED_COMMUNICATION__',
			'__URL_INVOICE__',
		],
		'member' => [
			'__MEMBER_ADDRESS__',
			'__MEMBER_BIRTH__',
			'__MEMBER_COMPANY__',
			'__MEMBER_COUNTRY__',
			'__MEMBER_EMAIL__',
			'__MEMBER_FIRSTNAME__',
			'__MEMBER_FIRST_SUBSCRIPTION_DATE_END_RFC__',
			'__MEMBER_FIRST_SUBSCRIPTION_DATE_END__',
			'__MEMBER_FIRST_SUBSCRIPTION_DATE_RFC__',
			'__MEMBER_FIRST_SUBSCRIPTION_DATE_START_RFC__',
			'__MEMBER_FIRST_SUBSCRIPTION_DATE_START__',
			'__MEMBER_FIRST_SUBSCRIPTION_DATE__',
			'__MEMBER_FULLNAME__',
			'__MEMBER_ID__',
			'__MEMBER_LASTNAME__',
			'__MEMBER_LAST_SUBSCRIPTION_DATE_END_RFC__',
			'__MEMBER_LAST_SUBSCRIPTION_DATE_END__',
			'__MEMBER_LAST_SUBSCRIPTION_DATE_RFC__',
			'__MEMBER_LAST_SUBSCRIPTION_DATE_START_RFC__',
			'__MEMBER_LAST_SUBSCRIPTION_DATE_START__',
			'__MEMBER_LAST_SUBSCRIPTION_DATE__',
			'__MEMBER_LOGIN__',
			'__MEMBER_NOTE_PRIVATE__',
			'__MEMBER_NOTE_PUBLIC__',
			'__MEMBER_PASSWORD__',
			'__MEMBER_PHONEMOBILE__',
			'__MEMBER_PHONEPRO__',
			'__MEMBER_PHONE__',
			'__MEMBER_PHOTO__',
			'__MEMBER_STATE__',
			'__MEMBER_TITLE__',
			'__MEMBER_TOWN__',
			'__MEMBER_TYPE__',
			'__MEMBER_USER_LOGIN_INFORMATION__',
			'__MEMBER_ZIP__',
		],
		'mycompany' => [
			'__MYCOMPANY_ADDRESS__',
			'__MYCOMPANY_CAPITAL__',
			'__MYCOMPANY_COUNTRY_CODE__',
			'__MYCOMPANY_COUNTRY_ID__',
			'__MYCOMPANY_COUNTRY__',
			'__MYCOMPANY_CURRENCY_CODE__',
			'__MYCOMPANY_EMAIL__',
			'__MYCOMPANY_FAX__',
			'__MYCOMPANY_FULLADDRESS__',
			'__MYCOMPANY_NAME__',
			'__MYCOMPANY_PHONEMOBILE__',
			'__MYCOMPANY_PHONE__',
			'__MYCOMPANY_PROFID10__',
			'__MYCOMPANY_PROFID1__',
			'__MYCOMPANY_PROFID2__',
			'__MYCOMPANY_PROFID3__',
			'__MYCOMPANY_PROFID4__',
			'__MYCOMPANY_PROFID5__',
			'__MYCOMPANY_PROFID6__',
			'__MYCOMPANY_PROFID7__',
			'__MYCOMPANY_PROFID8__',
			'__MYCOMPANY_PROFID9__',
			'__MYCOMPANY_STATE__',
			'__MYCOMPANY_TOWN__',
			'__MYCOMPANY_URL__',
			'__MYCOMPANY_VATNUMBER__',
			'__MYCOMPANY_ZIP__',
		],
		'object' => [
			'__DATE_CREATION__',
			'__DATE_DELIVERY_DAY_TEXT__',
			'__DATE_DELIVERY_DAY__',
			'__DATE_DELIVERY_HH__',
			'__DATE_DELIVERY_MM__',
			'__DATE_DELIVERY_MON_TEXT__',
			'__DATE_DELIVERY_MON__',
			'__DATE_DELIVERY_SS__',
			'__DATE_DELIVERY_YEAR__',
			'__DATE_DELIVERY__',
			'__DATE_MODIFICATION__',
			'__DATE_VALIDATION__',
			'__DIRECTDOWNLOAD_URL_CONTRACT__',
			'__DIRECTDOWNLOAD_URL_FICHINTER__',
			'__DIRECTDOWNLOAD_URL_INVOICE__',
			'__DIRECTDOWNLOAD_URL_ORDER__',
			'__DIRECTDOWNLOAD_URL_PROPOSAL__',
			'__DIRECTDOWNLOAD_URL_SUPPLIER_INVOICE__',
			'__DIRECTDOWNLOAD_URL_SUPPLIER_ORDER__',
			'__DIRECTDOWNLOAD_URL_SUPPLIER_PROPOSAL__',
			'__ENTITY_ID__',
			'__EXPIRATION_DATE__',
			'__EXTRAFIELD_XXX__',
			'__ID__',
			'__LABEL__',
			'__NEWREF__',
			'__NOTE_PRIVATE__',
			'__NOTE_PUBLIC__',
			'__ONLINE_PAYMENT_TEXT_AND_URL__',
			'__ONLINE_PAYMENT_URL__',
			'__REFCLIENT__',
			'__REFSUPPLIER__',
			'__REF_CLIENT__',
			'__REF_SUPPLIER__',
			'__REF__',
			'__SECUREKEYPAYMENT_CONTRACTLINE__',
			'__SECUREKEYPAYMENT_INVOICE__',
			'__SECUREKEYPAYMENT_MEMBER__',
			'__SECUREKEYPAYMENT_ORDER__',
			'__SECUREKEYPAYMENT__',
			'__SUPPLIER_ORDER_DATE_DELIVERY__',
			'__SUPPLIER_ORDER_DELAY_DELIVERY__',
		],
		'objectamount' => [
			'__AMOUNT_EXCL_TAX_FORMATED__',
			'__AMOUNT_EXCL_TAX_FORMATTED__',
			'__AMOUNT_EXCL_TAX_TEXTCURRENCY__',
			'__AMOUNT_EXCL_TAX_TEXT__',
			'__AMOUNT_EXCL_TAX__',
			'__AMOUNT_FORMATED__',
			'__AMOUNT_FORMATTED__',
			'__AMOUNT_MULTICURRENCY_FORMATED__',
			'__AMOUNT_MULTICURRENCY_TEXTCURRENCY__',
			'__AMOUNT_MULTICURRENCY_TEXT__',
			'__AMOUNT_MULTICURRENCY__',
			'__AMOUNT_REMAIN_FORMATED__',
			'__AMOUNT_REMAIN_FORMATTED__',
			'__AMOUNT_REMAIN__',
			'__AMOUNT_TAX2_FORMATED__',
			'__AMOUNT_TAX2_FORMATTED__',
			'__AMOUNT_TAX2__',
			'__AMOUNT_TAX3_FORMATED__',
			'__AMOUNT_TAX3_FORMATTED__',
			'__AMOUNT_TAX3__',
			'__AMOUNT_TEXTCURRENCY__',
			'__AMOUNT_TEXT__',
			'__AMOUNT_VAT_FORMATED__',
			'__AMOUNT_VAT_FORMATTED__',
			'__AMOUNT_VAT_TEXTCURRENCY__',
			'__AMOUNT_VAT_TEXT__',
			'__AMOUNT_VAT__',
			'__AMOUNT__',
			'__DATE_DUE_YMD_TEXT__',
			'__DATE_DUE_YMD__',
			'__DATE_YMD_TEXT__',
			'__DATE_YMD__',
			'__DEPOSIT_AMOUNT__',
			'__DEPOSIT_PERCENT__',
			'__MULTICURRENCY_CODE__',
			'__SIMPLE_HTML_TABLE__',
			'__TOTAL_HT__',
			'__TOTAL_TTC__',
			'__TOTAL_VAT__',
		],
		'order' => [
			'__DIRECTDOWNLOAD_URL_ORDER__',
			'__URL_ORDER__',
		],
		'project' => [
			'__PROJECT_ID__',
			'__PROJECT_NAME__',
			'__PROJECT_NOTE_PRIVATE__',
			'__PROJECT_NOTE_PUBLIC__',
			'__PROJECT_REF__',
		],
		'propal' => [
			'__DIRECTDOWNLOAD_URL_PROPOSAL__',
			'__ONLINE_SIGN_URL__',
			'__URL_PROPOSAL__',
		],
		'reception' => [
			'__RECEPTIONTRACKNUMURL__',
			'__RECEPTIONTRACKNUM__',
		],
		'recruitment' => [
			'__CANDIDATE_FIRSTNAME__',
			'__CANDIDATE_FULLNAME__',
			'__CANDIDATE_LASTNAME__',
		],
		'shipping' => [
			'__ONLINE_SIGN_URL__',
			'__SHIPPINGMETHOD__',
			'__SHIPPINGTRACKNUMURL__',
			'__SHIPPINGTRACKNUM__',
			'__URL_SHIPMENT__',
		],
		'supplier_invoice' => [
			'__DIRECTDOWNLOAD_URL_SUPPLIER_INVOICE__',
			'__URL_SUPPLIER_INVOICE__',
		],
		'supplier_order' => [
			'__DIRECTDOWNLOAD_URL_SUPPLIER_ORDER__',
		],
		'supplier_payment' => [
			'__SUPPLIER_PAYMENT_INVOICES_LIST__',
			'__SUPPLIER_PAYMENT_INVOICES_TOTAL__',
		],
		'supplier_proposal' => [
			'__DIRECTDOWNLOAD_URL_SUPPLIER_PROPOSAL__',
			'__URL_SUPPLIER_PROPOSAL__',
		],
		'system' => [
			'__DOL_MAIN_URL_ROOT__',
		],
		'thirdparty' => [
			'__THIRDPARTY_ADDRESS__',
			'__THIRDPARTY_CODE_CLIENT__',
			'__THIRDPARTY_CODE_FOURNISSEUR__',
			'__THIRDPARTY_COUNTRY_CODE__',
			'__THIRDPARTY_COUNTRY_ID__',
			'__THIRDPARTY_EMAIL_URLENCODED__',
			'__THIRDPARTY_EMAIL__',
			'__THIRDPARTY_FAX__',
			'__THIRDPARTY_IDPROF10__',
			'__THIRDPARTY_IDPROF1__',
			'__THIRDPARTY_IDPROF2__',
			'__THIRDPARTY_IDPROF3__',
			'__THIRDPARTY_IDPROF4__',
			'__THIRDPARTY_IDPROF5__',
			'__THIRDPARTY_IDPROF6__',
			'__THIRDPARTY_IDPROF7__',
			'__THIRDPARTY_IDPROF8__',
			'__THIRDPARTY_IDPROF9__',
			'__THIRDPARTY_ID__',
			'__THIRDPARTY_NAME_ALIAS__',
			'__THIRDPARTY_NAME__',
			'__THIRDPARTY_NOTE_PRIVATE__',
			'__THIRDPARTY_NOTE_PUBLIC__',
			'__THIRDPARTY_PHONE__',
			'__THIRDPARTY_STATE__',
			'__THIRDPARTY_TOWN__',
			'__THIRDPARTY_TVAINTRA__',
			'__THIRDPARTY_URL_URLENCODED__',
			'__THIRDPARTY_URL__',
			'__THIRDPARTY_ZIP__',
		],
		'ticket' => [
			'__TICKET_ANALYTIC_CODE__',
			'__TICKET_CATEGORY_LABEL__',
			'__TICKET_CATEGORY__',
			'__TICKET_MANAGEMENT_URL__',
			'__TICKET_MESSAGE__',
			'__TICKET_PROGRESSION__',
			'__TICKET_PUBLIC_URL__',
			'__TICKET_SEVERITY_LABEL__',
			'__TICKET_SEVERITY__',
			'__TICKET_SUBJECT__',
			'__TICKET_TRACKID__',
			'__TICKET_TYPE_LABEL__',
			'__TICKET_TYPE__',
			'__TICKET_USER_ASSIGN__',
		],
		'user' => [
			'__SENDEREMAIL_SIGNATURE__',
			'__USER_CREATE__',
			'__USER_EMAIL__',
			'__USER_FAX__',
			'__USER_FIRSTNAME__',
			'__USER_FULLNAME__',
			'__USER_ID__',
			'__USER_JOB__',
			'__USER_LASTNAME__',
			'__USER_LOGIN__',
			'__USER_PHONEMOBILE__',
			'__USER_PHONEPRO__',
			'__USER_PHONE__',
			'__USER_REMOTE_IP__',
			'__USER_SIGNATURE__',
			'__USER_SUPERVISOR_ID__',
			'__USER_VCARD_URL__',
		],
	];

	/**
	 * The categories of the dictionary: category key, tag list.
	 *
	 * @return array<string, list<string>> Sorted by category key
	 */
	public static function getCategories()
	{
		return self::CATEGORIES;
	}

	/**
	 * Every tag of the dictionary, unique and sorted.
	 *
	 * @return list<string>
	 */
	public static function getAllTags()
	{
		$all = array();
		foreach (self::CATEGORIES as $tags) {
			foreach ($tags as $tag) {
				$all[$tag] = true;
			}
		}
		$all = array_keys($all);
		sort($all);
		return $all;
	}

	/**
	 * The category of a tag: the first category of the dictionary
	 * listing it, or null when the tag is unknown.
	 *
	 * @param string $tag Tag with its underscores, for example __ID__
	 * @return string|null
	 */
	public static function getCategoryOf($tag)
	{
		foreach (self::CATEGORIES as $category => $tags) {
			if (in_array($tag, $tags)) {
				return $category;
			}
		}
		return null;
	}
}
