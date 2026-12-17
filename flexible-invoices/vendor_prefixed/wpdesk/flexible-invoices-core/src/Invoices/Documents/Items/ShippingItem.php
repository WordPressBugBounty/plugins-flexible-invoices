<?php

namespace WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Documents\Items;

/**
 * Shipping line on an invoice, with the WooCommerce order item it was copied from.
 */
class ShippingItem extends DocumentItem
{
    const TYPE = 'shipping';
    public function __construct()
    {
        parent::__construct();
        $this->data = array_merge($this->data, ['wc_item_type' => 'shipping', 'wc_order_item_id' => 0]);
    }
    /**
     * @param string $wc_item_type
     *
     * @return $this
     */
    public function set_wc_item_type(string $wc_item_type = 'shipping'): Item
    {
        $this->data['wc_item_type'] = $wc_item_type;
        return $this;
    }
    /**
     * @param int $wc_order_item_id
     *
     * @return $this
     */
    public function set_wc_order_item_id(int $wc_order_item_id): Item
    {
        $this->data['wc_order_item_id'] = $wc_order_item_id;
        return $this;
    }
}
