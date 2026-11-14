<?php

  class order {
    var $info, $totals, $products, $customer, $delivery, $billing, $content_type;

    public function __construct($order_amount = '')
    { 
      $this->info = array();
      $this->totals = array();
      $this->products = array();
      $this->customer = array();
      $this->delivery = array();

      if (isset($order_amount) && !is_null($order_amount))
      {
          $this->query($order_amount);
      }
    }

    public function query($order_amount)
    {
        global $languages_id;
	
        if(isset($_SESSION["card_id"]) && !empty($_SESSION["card_id"])){
        	$QUERY = "SELECT username, credit, lastname, firstname, address, city, state, country, zipcode, phone, email, fax, status, currency, language FROM cc_card WHERE id = '".$_SESSION["card_id"]."'";
        }else{
        	echo "ERROR";
        	die();
        }

        $DBHandle_max  = DbConnect();
        $resmax = $DBHandle_max -> query($QUERY);
        $numrow = $resmax -> numRows();
        if ($numrow == 0) {exit();}
        $customer_info =$resmax -> fetchRow();
        if ($customer_info [12] != "1" && $customer_info [12] != "8") {
			exit();
		}

        $order = $customer_info;


      $this->info = array('currency' => isset($A2B->config["paypal"]['currency_code'])?$A2B->config["paypal"]['currency_code']:null,
                          'date_purchased' => '',
                          'orders_status' => '',
                          'last_modified' => '',
                          'total' => strip_tags($order_amount),
                          'shipping_method' => '');

      $this->customer = array('name' => $order['username'],
                              'company' => '',
                              'street_address' => $order['address'],
                              'suburb' => '',
                              'city' => $order['city'],
                              'postcode' => $order['zipcode'],
                              'state' => $order['state'],
                              'country' => $order['country'],
                              'format_id' => '',
                              'email_address' => $order['email']);

      $this->delivery = array('name' => $order['username'],
                              'company' => '',
                              'street_address' => $order['address'],
                              'suburb' => '',
                              'city' => $order['city'],
                              'postcode' => $order['zipcode'],
                              'state' => $order['state'],
                              'country' => $order['country'],
                              'format_id' => '');

      if (empty($this->delivery['name']) && empty($this->delivery['street_address']))
      {
        $this->delivery = false;
      }

      $this->billing = array('firstname' => $order['firstname'],
                             'lastname' => $order['lastname'],
                             'name' => $order['firstname'],
                             'company' => '',
                             'street_address' => $order['address'],
                             'suburb' => '',
                             'city' => $order['city'],
                             'postcode' => $order['zipcode'],
                             'state' => $order['state'],
                             'country' => $order['country'],
                             'format_id' => '');

          
    }
  }
?>
