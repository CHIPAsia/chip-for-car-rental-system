<?php

use FleetManagement\Models\Configuration\ConfigurationInterface;
use FleetManagement\Models\Language\LanguageInterface;
use FleetManagement\Models\Chip\ChipPaymentsTable;

require_once( 'FleetManagementPaymentInterface.php' );

if( !class_exists( 'ChipToFleetManagementTranspiler' ) ) {
  class ChipToFleetManagementTranspiler implements \FleetManagementPaymentInterface {
    const PAYMENT_METHOD                = true;
    const CHIP_CAR_RENTAL_VERSION       = '1.1.0';
    protected $conf                     = null;
    protected $lang                     = null;
    protected $settings                 = array();
    protected $debugMode                = 0;
    protected $fields                   = array();
    protected $use_ssl                  = true;
    protected $paymentMethodId          = 0;
    protected $paymentMethodCode        = 'CHIP';
    protected $businessEmail            = '';
    protected $payInCurrencyRate        = 1.0000;
    protected $payInCurrencyCode        = 'MYR';
    protected $payInCurrencySymbol      = 'RM';
    protected $currencyCode             = 'MYR';
    protected $currencySymbol           = 'RM';
    // Testing (true) or regular domain (false)
    protected $useSandbox               = false;
    protected $companyName              = '';
    protected $companyPhone             = '';
    protected $companyEmail             = '';
    protected $paymentCancelledPageId   = 0;
    protected $orderConfirmedPageId     = 0;
    protected $sendNotifications        = 0;
    protected $publicKey                = '';
    protected $privateKey               = '';

    /**
      * @param ConfigurationInterface &$paramConf
      * @param LanguageInterface &$paramLang
      * @param array $paramSettings
      * @param array $paramPaymentMethodDetails
      */
    public function __construct(ConfigurationInterface &$paramConf, LanguageInterface &$paramLang, array $paramSettings, array $paramPaymentMethodDetails) {
      // Set class settings
      $this->conf = $paramConf;
      // Already sanitized before in it's constructor. Too much sanitization will kill the system speed
      $this->lang = $paramLang;
      // Set saved settings
      $this->settings = $paramSettings;

      // Process payment method details
      $this->paymentMethodId = isset($paramPaymentMethodDetails['payment_method_id']) ? abs(intval($paramPaymentMethodDetails['payment_method_id'])) : 0;
      $this->paymentMethodCode = isset($paramPaymentMethodDetails['payment_method_code']) ? sanitize_text_field($paramPaymentMethodDetails['payment_method_code']) : "";
      $this->businessEmail = isset($paramPaymentMethodDetails['payment_method_email']) ? sanitize_email($paramPaymentMethodDetails['payment_method_email']) : "";
      $this->payInCurrencyRate = isset($paramPaymentMethodDetails['pay_in_currency_rate']) ? floatval($paramPaymentMethodDetails['pay_in_currency_rate']) : 1.000;
      $fallback_currency = !empty($paramSettings['conf_currency_code']) ? sanitize_text_field($paramSettings['conf_currency_code']) : 'MYR';
      $this->payInCurrencyCode = !empty($paramPaymentMethodDetails['pay_in_currency_code']) ? sanitize_text_field($paramPaymentMethodDetails['pay_in_currency_code']) : $fallback_currency;
      $this->payInCurrencyCode = strtoupper($this->payInCurrencyCode);
      $this->payInCurrencySymbol = !empty($paramPaymentMethodDetails['pay_in_currency_symbol']) ? sanitize_text_field($paramPaymentMethodDetails['pay_in_currency_symbol']) : '';
      $this->useSandbox = !empty($paramPaymentMethodDetails['sandbox_mode']) ? true : false;
      $this->publicKey = !empty($paramPaymentMethodDetails['public_key']) ? sanitize_text_field($paramPaymentMethodDetails['public_key']) : '';
      $this->privateKey = !empty($paramPaymentMethodDetails['private_key']) ? sanitize_text_field($paramPaymentMethodDetails['private_key']) : '';

      // Process settings
      $this->currencyCode = isset($paramSettings['conf_currency_code']) ? sanitize_text_field($paramSettings['conf_currency_code']) : 'MYR';
      $this->currencySymbol = isset($paramSettings['conf_currency_symbol']) ? sanitize_text_field($paramSettings['conf_currency_symbol']) : 'RM';
      $this->companyName = isset($paramSettings['conf_company_name']) ? sanitize_text_field($paramSettings['conf_company_name']) : 'Product Name';
      $this->companyPhone = isset($paramSettings['conf_company_phone']) ? sanitize_text_field($paramSettings['conf_company_phone']) : '';
      $this->companyEmail = isset($paramSettings['conf_company_email']) ? sanitize_email($paramSettings['conf_company_email']) : '';
      $this->paymentCancelledPageId = isset($paramSettings['conf_cancelled_payment_page_id']) ? abs(intval($paramSettings['conf_cancelled_payment_page_id'])) : 0;
      $this->orderConfirmedPageId = isset($paramSettings['conf_confirmation_page_id']) ? abs(intval($paramSettings['conf_confirmation_page_id'])) : 0;
      $this->sendNotifications = isset($paramSettings['conf_send_emails']) ? abs(intval($paramSettings['conf_send_emails'])) : 0;

      $this->create_necessary_table();
    }

    private function create_necessary_table() {
      if (!get_option( 'chip_car_rental_table' )) {
        $chip_table = new ChipPaymentsTable($this->conf, $this->lang, $this->settings, get_current_blog_id());
        $chip_table->create();
        update_option('chip_car_rental_table', 'set');
      }

      if ( get_option( 'chip_car_rental_table_version' ) !== '2' ) {
        $chip_table = new ChipPaymentsTable($this->conf, $this->lang, $this->settings, get_current_blog_id());

        if ( $chip_table->add_amount_columns() ) {
          update_option('chip_car_rental_table_version', '2');
        } else {
          error_log( 'CHIP car rental: failed to add purchase amount columns to chip_payments' );
        }
      }
    }
        
    public function inDebug() {
      return ($this->debugMode >= 1 ? true : false);
    }

    public function getDescriptionHTML($paramCurrentDescription, $paramTotalPayNow = '0.00') {
      return $paramCurrentDescription;
    }

    /**
      * @param string $paramOrderCode
      * @param string $paramTotalPayNow
      * @return array(
      *   'payment_completed_transaction_id' => 0, // '0' if no transactions were processed
      *   'currency_code' => '',  // Leave blank if no transactions were processed
      *   'currency_symbol' => '',  // Leave blank if no transactions were processed
      *   'amount' => 0.00,  // Leave blank if no transactions were processed
      *   'errors' => array(), // Array
      *   'debug_messages' => array(),  // Array
      *   'trusted_output_html' => '', // String, leave blank if no data needs to be returned
      * );
      */
    public function getProcessingPage($paramOrderCode, $paramTotalPayNow = '0.00') {

      $validPositiveTotalPayNow = $paramTotalPayNow > 0 ? floatval($paramTotalPayNow) : 0.00;
      $purchase_amount = (int) round( $validPositiveTotalPayNow * 100 );
      $secret_key = $this->privateKey;

      // if ( !$paramTotalPayNow > 0 ) {
        
      // }

      $notifyURL = site_url().'/?__'.$this->conf->getPluginPrefix().'api=1&ext_code='.$this->conf->getExtCode();
      $notifyURL .= '&ext_action=payment-callback&payment_method_id='.$this->paymentMethodId;
      $notifyURL .= '&paramOrderCode=' . $paramOrderCode;

      $customer_email = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
      $customer_first_name = isset( $_POST['customer_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_first_name'] ) ) : '';

      $params = [
        'client' => [
          'email' => $customer_email,
          'full_name' => substr( $customer_first_name, 0, 128),
        ],
        'purchase' => [
          'products' => [
            [
              'name' => substr($this->conf->getExtName(), 0, 256),
              'price' => $purchase_amount,
            ]
          ],
          'currency' => $this->payInCurrencyCode,
          'timezone' => 'Asia/Kuala_Lumpur',
        ],
        'brand_id' => $this->publicKey,
        'creator_agent' => 'CarRentalSystem: v' . self::CHIP_CAR_RENTAL_VERSION,
        'reference' => substr( $paramOrderCode, 0, 128 ),
        'success_callback' => $notifyURL,
        'success_redirect' => $notifyURL . '&chip_redirect=true',
        'cancel_redirect' => $notifyURL . '&chip_redirect=true',
        'failure_redirect' => $notifyURL . '&chip_redirect=true',
      ];

      list( $return, $curl_errno, $http_status ) = $this->gateway_request(
        'https://gate.chip-in.asia/api/v1/purchases/',
        array('Content-Type: application/json' , "Authorization: Bearer $secret_key" ),
        json_encode($params)
      );

      $chip_purchase = json_decode( (string) $return, true );

      $output = '<h2>CHIP purchase creation failed</h2>';
      $errors = [];

      if ( $curl_errno === 0 && $http_status >= 200 && $http_status < 300 && is_array($chip_purchase) AND isset($chip_purchase['checkout_url'])) {
        $chip_table = new ChipPaymentsTable($this->conf, $this->lang, $this->settings, get_current_blog_id());
        $chip_table_name = $chip_table->getTableName();
        
        
        global $wpdb;

        $purchase_currency = $this->payInCurrencyCode;

        $inserted = $wpdb->query( 
          $wpdb->prepare( 
            "INSERT INTO $chip_table_name (
              purchase_slug, purchase_reference, purchase_amount, purchase_currency
            ) values
            (
              %s, %s, %d, %s
            )",
            $chip_purchase['id'],
            $chip_purchase['reference'],
            $purchase_amount,
            $purchase_currency
          )
        );

        if ( !$inserted ) {
          error_log( 'CHIP car rental: failed to record purchase ' . json_encode( array( 'reference' => $chip_purchase['reference'] ) ) );
          $errors = array( 'Failed to record purchase' );
          $chip_purchase = array();
        } else {
          $checkout_url = esc_url_raw( $chip_purchase['checkout_url'], array( 'https' ) );
          if ( $checkout_url === '' ) {
            error_log( 'CHIP car rental: invalid checkout URL returned for reference ' . json_encode( array( 'reference' => $chip_purchase['reference'] ) ) );
            $errors = array( 'Invalid checkout URL' );
            $chip_purchase = array();
          } else {
            $output = '<script type="text/javascript">window.location.replace(' . wp_json_encode( $checkout_url ) . ');</script>';
          }
        }
      } else {
        $errors = is_array( $chip_purchase ) ? $chip_purchase : array( 'Payment gateway request failed' );
        $chip_purchase = array();
      }

      return array(
        'payment_completed_transaction_id' => 0,
        'currency_code' => $this->payInCurrencyCode,
        'currency_symbol' => $this->payInCurrencySymbol,
        'amount' => $validPositiveTotalPayNow,
        'errors' => $errors,
        'debug_messages' => $chip_purchase,
        'trusted_output_html' => $output,
      );
    }

    /**
     * Perform an authenticated CHIP API request with TLS verification and transport checks.
     *
     * @return array{0: string|false, 1: int, 2: int} response body, curl errno, HTTP status
     */
    private function gateway_request( $url, $headers, $postfields = null ) {
      $process = curl_init( $url );
      curl_setopt( $process, CURLOPT_HEADER, 0 );
      curl_setopt( $process, CURLOPT_HTTPHEADER, $headers );
      curl_setopt( $process, CURLOPT_TIMEOUT, 30 );
      curl_setopt( $process, CURLOPT_RETURNTRANSFER, 1 );
      curl_setopt( $process, CURLOPT_SSL_VERIFYPEER, true );
      curl_setopt( $process, CURLOPT_SSL_VERIFYHOST, 2 );

      if ( $postfields !== null ) {
        curl_setopt( $process, CURLOPT_POSTFIELDS, $postfields );
      }

      $return = curl_exec( $process );
      $curl_errno = curl_errno( $process );
      $http_status = (int) curl_getinfo( $process, CURLINFO_HTTP_CODE );
      curl_close( $process );

      if ( $curl_errno !== 0 ) {
        error_log( 'CHIP gateway request failed: curl errno ' . $curl_errno );
      }

      return array( $return, $curl_errno, $http_status );
    }

    /**
     * Fetch and cache the account public key used to verify X-Signature.
     *
     * @return string|null PEM public key, or null when it cannot be fetched.
     */
    private function get_webhook_public_key( $force_refresh = false ) {
      $cache_key = 'chip_car_rental_public_key_' . md5( $this->privateKey );

      if ( ! $force_refresh ) {
        $cached = get_option( $cache_key );

        if ( is_string( $cached ) && strpos( $cached, 'BEGIN PUBLIC KEY' ) !== false ) {
          return $cached;
        }
      }

      list( $return, $curl_errno, $http_status ) = $this->gateway_request(
        'https://gate.chip-in.asia/api/v1/public_key/',
        array( "Authorization: Bearer " . $this->privateKey )
      );

      if ( $curl_errno !== 0 || $http_status < 200 || $http_status >= 300 || !is_string( $return ) || $return === '' ) {
        return null;
      }

      $result = json_decode( $return, true );

      // Error objects come back as {"errors": {...}}.
      if ( is_array( $result ) ) {
        return null;
      }

      if ( is_string( $result ) ) {
        $public_key = str_replace( '\n', "\n", trim( $result, "\"" ) );
      } else {
        $public_key = trim( $return );
      }

      if ( strpos( $public_key, 'BEGIN PUBLIC KEY' ) === false ) {
        return null;
      }

      update_option( $cache_key, $public_key, false );

      // The option name embeds md5(private key); remove orphaned keys after a credential rotation.
      global $wpdb;
      $orphan_options = $wpdb->get_col(
        $wpdb->prepare(
          "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s",
          $wpdb->esc_like( 'chip_car_rental_public_key_' ) . '%',
          $cache_key
        )
      );
      foreach ( (array) $orphan_options as $orphan_option ) {
        delete_option( $orphan_option );
      }

      return $public_key;
    }

    /**
     * Verify an X-Signature header (RSA PKCS#1 v1.5, SHA-256, base64) against the body.
     *
     * @return bool
     */
    private function verify_signature( $content, $signature, $public_key ) {
      if ( !is_string( $public_key ) || $public_key === '' || !is_string( $signature ) || $signature === '' ) {
        return false;
      }

      $decoded_signature = base64_decode( $signature, true );

      if ( $decoded_signature === false ) {
        return false;
      }

      return openssl_verify( (string) $content, $decoded_signature, $public_key, 'sha256WithRSAEncryption' ) === 1;
    }

    /**
     * Log and answer a rejected callback.
     *
     * Webhook callers get a plain 4xx so the gateway can retry; browser returns
     * get a readable error page instead of an empty 400.
     *
     * @return void
     */
    private function reject_callback( $status, $reason, $context, $is_webhook ) {
      $context['reason'] = $reason;
      error_log( 'CHIP callback rejected: ' . json_encode( $context ) );

      if ( $is_webhook ) {
        status_header( $status );
        exit( 'Callback rejected' );
      }

      wp_die(
        esc_html( 'We could not verify this payment. Please contact us with your reservation reference.' ),
        '',
        array( 'response' => $status )
      );
    }

    /**
     * Acquire a MySQL advisory lock for an order callback; returns the lock name or '' on failure.
     *
     * @return string
     */
    private function acquire_callback_lock( $key ) {
      global $wpdb;
      $lock_name = 'chip_car_rental_' . md5( (string) $key );
      $acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock_name ) );

      return (string) $acquired === '1' ? $lock_name : '';
    }

    private function release_callback_lock( $lock_name ) {
      global $wpdb;
      if ( $lock_name !== '' ) {
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
      }
    }

    /**
     * Process the gateway callback: verify X-Signature, bind and validate the purchase,
     * then confirm the order (for paid purchases) under a short per-order lock.
     *
     * @return array(
     *   'authorized' => false, // Bool
     *   'order_code' => '', // return '' if no order were processed
     *   'action' => '', // 'PAYMENT_COMPLETED' when paid
     *   'transaction_id' => 0, // '0' if no transactions were processed
     *   'currency_code' => '',  // Leave blank if no transactions were processed
     *   'currency_symbol' => '',  // Leave blank if no transactions were processed
     *   'amount' => 0.00,  // Leave blank if no transactions were processed
     *   'errors' => array(), // Array
     *   'debug_messages' => array(),  // Array
     *   'trusted_output_html' => '', // String, leave blank if no data needs to be returned
     * )
     */
    public function processCallback() {
      $paramOrderCode = '';
      $is_webhook = isset( $_SERVER['HTTP_X_SIGNATURE'] );
      global $wpdb;

      if ( $is_webhook ) {
        $content = file_get_contents( 'php://input' );
        $signature = trim( (string) $_SERVER['HTTP_X_SIGNATURE'] );
        $public_key = $this->get_webhook_public_key();

        if ( !is_string( $public_key ) || $public_key === '' ) {
          $public_key = $this->get_webhook_public_key( true );
          if ( !is_string( $public_key ) || $public_key === '' ) {
            $this->reject_callback( 503, 'public key unavailable', array(), $is_webhook );
          }
        }

        // The X-Signature header authenticates the webhook body. An invalid or
        // unverifiable signature must never be trusted to identify a purchase.
        // Retry once with a freshly fetched key so a rotated key is picked up.
        if ( !$this->verify_signature( $content, $signature, $public_key ) ) {
          $public_key = $this->get_webhook_public_key( true );
          if ( !is_string( $public_key ) || $public_key === '' ) {
            $this->reject_callback( 503, 'public key unavailable', array(), $is_webhook );
          }

          if ( !$this->verify_signature( $content, $signature, $public_key ) ) {
            $this->reject_callback( 403, 'invalid signature', array(), $is_webhook );
          }
        }

        $payment_payload = json_decode( $content, true );

        if ( !is_array( $payment_payload ) || empty( $payment_payload['id'] ) || empty( $payment_payload['reference'] ) ) {
          $this->reject_callback( 400, 'invalid payload', array(), $is_webhook );
        }

        $purchase_id = sanitize_text_field( $payment_payload['id'] );
        $paramOrderCode = sanitize_text_field( $payment_payload['reference'] );
      } elseif ( isset($_GET['chip_redirect']) AND isset($_GET['paramOrderCode']) ) {
        $paramOrderCode = sanitize_text_field( wp_unslash( $_GET['paramOrderCode'] ) );

        $chip_table = new ChipPaymentsTable($this->conf, $this->lang, $this->settings, get_current_blog_id());
        $chip_table_name = $chip_table->getTableName();

        $wpdb_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $chip_table_name WHERE purchase_reference = %s ORDER BY id DESC LIMIT 1", $paramOrderCode ) );

        if ( empty( $wpdb_row ) || empty( $wpdb_row->purchase_slug ) ) {
          $this->reject_callback( 404, 'unknown purchase', array( 'reference' => $paramOrderCode ), $is_webhook );
        }

        $purchase_id = sanitize_text_field( $wpdb_row->purchase_slug );
      } else {
        exit('Unexpected return');
      }

      $secret_key = $this->privateKey;

      list( $return, $curl_errno, $http_status ) = $this->gateway_request(
        'https://gate.chip-in.asia/api/v1/purchases/' . rawurlencode( $purchase_id ) . '/',
        array( "Authorization: Bearer $secret_key" )
      );

      if ( $curl_errno !== 0 || $http_status < 200 || $http_status >= 300 ) {
        $this->reject_callback( 502, 'purchase request failed', array( 'purchase_id' => $purchase_id, 'http_status' => $http_status ), $is_webhook );
      }

      $payment = json_decode( (string) $return, true );

      if ( !is_array( $payment ) || empty( $payment['id'] ) || empty( $payment['reference'] ) ) {
        $this->reject_callback( 502, 'invalid purchase response', array( 'purchase_id' => $purchase_id ), $is_webhook );
      }

      // The purchase fetched from the gateway must belong to the order this
      // callback was sent for, and must be the purchase we recorded for it.
      if ( (string) $payment['id'] !== (string) $purchase_id || (string) $payment['reference'] !== (string) $paramOrderCode ) {
        $this->reject_callback(
          400,
          'purchase does not match order',
          array( 'purchase_id' => $purchase_id, 'reference' => $paramOrderCode, 'payment_reference' => $payment['reference'] ),
          $is_webhook
        );
      }

      // The purchase must belong to this payment method's brand. A purchase
      // from another brand in the same account must not settle this order.
      $payload_brand = isset( $payment['brand_id'] ) && is_scalar( $payment['brand_id'] ) ? strtolower( (string) $payment['brand_id'] ) : '';
      $own_brand = strtolower( (string) $this->publicKey );

      if ( $payload_brand === '' || $own_brand === '' || $payload_brand !== $own_brand ) {
        $this->reject_callback( 400, 'brand mismatch', array( 'purchase_id' => $purchase_id, 'reference' => $paramOrderCode ), $is_webhook );
      }

      // The purchase id must be a row this site recorded for the same order.
      $chip_table = new ChipPaymentsTable($this->conf, $this->lang, $this->settings, get_current_blog_id());
      $chip_table_name = $chip_table->getTableName();
      $stored_purchase = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $chip_table_name WHERE purchase_slug = %s", $payment['id'] ) );

      if ( empty( $stored_purchase ) || (string) $stored_purchase->purchase_reference !== (string) $payment['reference'] ) {
        $this->reject_callback( 400, 'purchase not recorded for order', array( 'purchase_id' => $payment['id'], 'reference' => $paramOrderCode ), $is_webhook );
      }

      $isPaid = ( isset( $payment['status'] ) && $payment['status'] === 'paid' );

      if ( $isPaid ) {
        $expected_amount = isset( $stored_purchase->purchase_amount ) ? (int) $stored_purchase->purchase_amount : null;
        $expected_currency = isset( $stored_purchase->purchase_currency ) ? strtoupper( (string) $stored_purchase->purchase_currency ) : '';
        $paid_amount_raw = isset( $payment['payment']['amount'] ) ? $payment['payment']['amount'] : null;
        if ( is_int( $paid_amount_raw ) ) {
          $paid_amount = $paid_amount_raw;
        } elseif ( is_string( $paid_amount_raw ) && ctype_digit( $paid_amount_raw ) ) {
          $paid_amount = (int) $paid_amount_raw;
        } else {
          $paid_amount = null;
        }
        $paid_currency = isset( $payment['payment']['currency'] ) ? strtoupper( (string) $payment['payment']['currency'] ) : '';

        // Confirm only when the gateway reports the exact amount and currency
        // the purchase was created for.
        if ( $expected_amount === null || $expected_amount <= 0 || $paid_amount === null || $paid_amount !== $expected_amount || $expected_currency === '' || $paid_currency !== $expected_currency ) {
          $this->reject_callback(
            400,
            'amount or currency mismatch',
            array(
              'purchase_id' => $payment['id'],
              'reference' => $paramOrderCode,
              'expected_amount' => $expected_amount,
              'paid_amount' => $paid_amount,
              'expected_currency' => $expected_currency,
              'paid_currency' => $paid_currency,
            ),
            $is_webhook
          );
        }
      }

      $objOrdersObserver = new \FleetManagement\Models\Order\OrdersObserver($this->conf, $this->lang, $this->settings);
      $objInvoicesObserver = new \FleetManagement\Models\Invoice\InvoicesObserver($this->conf, $this->lang, $this->settings);
      $objOrderNotificationsObserver = new \FleetManagement\Models\Order\OrderNotificationsObserver($this->conf, $this->lang, $this->settings);

      $orderId = $objOrdersObserver->getIdByCode($paramOrderCode);

      if ( empty( $orderId ) ) {
        $this->reject_callback( 404, 'unknown order', array( 'reference' => $paramOrderCode ), $is_webhook );
      }

      $lock_name = '';
      if ( $isPaid ) {
        $lock_name = $this->acquire_callback_lock( $orderId );
        if ( $lock_name === '' ) {
          $this->reject_callback( 503, 'callback lock unavailable', array( 'reference' => $paramOrderCode ), $is_webhook );
        }
      }

      $objOrder = new \FleetManagement\Models\Order\Order($this->conf, $this->lang, $this->settings, $orderId);
      $overallInvoiceId = $objInvoicesObserver->getIdByParams('OVERALL', $orderId, -1);
      $objOverallInvoice = new \FleetManagement\Models\Invoice\Invoice($this->conf, $this->lang, $this->settings, $overallInvoiceId);
      $customerId = $objOrder->getCustomerId();
      $objCustomer = new \FleetManagement\Models\Customer\Customer($this->conf, $this->lang, $this->settings, $customerId);

      $action = '';
      $paramTransactionAmount = '';
      $errorMessages = array();

      $confirmURL = $this->orderConfirmedPageId > 0 ? $this->lang->getTranslatedURL($this->orderConfirmedPageId) : site_url();
      $cancelURL = $this->paymentCancelledPageId > 0 ? $this->lang->getTranslatedURL($this->paymentCancelledPageId) : site_url();

      $url = $confirmURL;

      if ( $isPaid ){

        $action = 'PAYMENT_COMPLETED';

        if ( $objOrder->isPaid() ) {
          // The order has been paid. Do nothing
        } else {
          $paramTransactionAmount = abs(floatval($payment['payment']['amount'] / 100));

          $transactionDateI18n = date_i18n(get_option('date_format'), time() + get_option('gmt_offset') * 3600, true);
          $transactionTimeI18n = date_i18n(get_option('time_format'), time() + get_option('gmt_offset') * 3600, true);
          $transactionType = $this->lang->getText('LANG_TRANSACTION_TYPE_PAYMENT_TEXT');
          $transactionAmount = sanitize_text_field( $paid_currency !== '' ? $paid_currency : $this->payInCurrencyCode ) . ' ' . floatval($paramTransactionAmount);
  
          $paymentHTML_ToAppend = '<!-- EXTERNAL TRANSACTION DETAILS -->
          <br /><br />
          <h2>Reservation confirmed</h2>
          <p>Thank you. We received your payment. Your reservation is now confirmed.</p>
          <table style="font-family:Verdana, Geneva, sans-serif; font-size: 12px; background-color:#eeeeee; width:840px; border:none;" cellpadding="5" cellspacing="1">
          <tr>
          <td align="left" width="30%" style="font-weight:bold; background-color:#ffffff; padding-left:5px;">' . $this->lang->escHTML('LANG_TRANSACTION_DATE_TEXT') . '</td>
          <td align="left" style="background-color:#ffffff; padding-left:5px;">' . $transactionDateI18n . ' ' . $transactionTimeI18n . '</td>
          </tr>
          <tr>
          <td align="left" style="font-weight:bold; background-color:#ffffff; padding-left:5px;">' . $this->lang->escHTML('LANG_TRANSACTION_TYPE_TEXT') . '</td>
          <td align="left" style="background-color:#ffffff; padding-left:5px;">' . esc_html($transactionType) . '</td>
          </tr>
          <tr>
          <td align="left" style="font-weight:bold; background-color:#ffffff; padding-left:5px;">' . $this->lang->escHTML('LANG_TRANSACTION_AMOUNT_TEXT') . '</td>
          <td align="left" style="background-color:#ffffff; padding-left:5px;">' . esc_html($transactionAmount) . '</td>
          </tr>
          <tr>
          <td align="left" style="font-weight:bold; background-color:#ffffff; padding-left:5px;">CHIP Purchase ID</td>
          <td align="left" style="background-color:#ffffff; padding-left:5px;">' . esc_html($payment['id']) . '</td>
          </tr>
          <tr>
          <td align="left" style="font-weight:bold; background-color:#ffffff; padding-left:5px;">Payment Method</td>
          <td align="left" style="background-color:#ffffff; padding-left:5px;">' . esc_html(strtoupper($payment['transaction_data']['payment_method'])) . '</td>
          </tr>
          </table>';
  
          
          $markedAsPaid = $objOrder->confirm($payment['id'], $objCustomer->getEmail());
          $appended = $objOverallInvoice->appendHTML_ToFinalInvoice($paymentHTML_ToAppend);
          
          $emailNotificationSent = false;
          if ($this->sendNotifications) {
            $emailNotificationSent = $objOrderNotificationsObserver->sendOrderConfirmedNotifications($orderId, true);
          }

          if($markedAsPaid && $this->sendNotifications == 1 && $emailNotificationSent === false)
          {
              $errorMessages[] = 'Failed: Reservation was marked as paid, but system was unable to send the confirmation email!';
          } else if($markedAsPaid === false)
          {
              $errorMessages[] = 'Failed: Reservation was not marked as paid!';
          } else if($appended === false)
          {
              $errorMessages[] = 'Failed: Transaction data was not appended to invoice!';
          }
        }
      } else {
        $url = $cancelURL;
        $errorMessages['message'] = 'payment not successful';
        error_log(
          'CHIP callback payment not successful: ' . json_encode(
            array(
              'reference' => $paramOrderCode,
              'purchase_id' => $payment['id'],
              'status' => isset( $payment['status'] ) ? $payment['status'] : '',
            )
          )
        );
      }

      $result = array(
        'authorized' => $isPaid,
        'order_code' => $paramOrderCode,
        'action' => $isPaid ? $action : '',
        'transaction_id' => $isPaid ? $payment['id'] : 0,
        'currency_code' => $isPaid && isset( $payment['payment']['currency'] ) ? $payment['payment']['currency'] : '',
        'currency_symbol' => $this->payInCurrencySymbol,
        'amount' => $isPaid ? $paramTransactionAmount : 0.00,
        'errors' => $errorMessages,
        'debug_messages' => $payment,
        'trusted_output_html' => header('location:' . $url),
      );

      if ( $lock_name !== '' ) {
        $this->release_callback_lock( $lock_name );
      }

      return $result;
    }
  }
}