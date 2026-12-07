<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_model extends CI_Model {

    public function get_financial_summary($start_date, $end_date) {
        $total_revenue   = 0;
        $online_revenue  = 0;
        $offline_revenue = 0;
        $cash_revenue    = 0;
        $qris_revenue    = 0;
        $total_orders    = 0;

        // 1. Ambil Pesanan Online (tabel orders)
        $this->db->where('DATE(created_at) >=', $start_date);
        $this->db->where('DATE(created_at) <=', $end_date);
        $this->db->where_not_in('order_status', ['cancelled', 'batal']);
        if ($this->db->table_exists('sales') && $this->db->field_exists('order_type', 'orders')) {
            $this->db->where('order_type', 'online');
        }
        $orders = $this->db->get('orders')->result_array();

        foreach ($orders as $o) {
            $amount = (int)$o['total_amount'];
            $total_revenue  += $amount;
            $online_revenue += $amount;
            $total_orders++;

            $method = strtolower($o['payment_method'] ?? 'cash');
            if ($method === 'cash' || $method === 'tunai') {
                $cash_revenue += $amount;
            } else {
                $qris_revenue += $amount;
            }
        }

        // 2. Ambil Penjualan POS Kasir (tabel sales)
        if ($this->db->table_exists('sales')) {
            $this->db->select('sales.*');
            $this->db->from('sales');
            if ($this->db->field_exists('stand_session_id', 'sales')) {
                $this->db->join('stand_sessions', 'stand_sessions.id = sales.stand_session_id', 'left');
                $this->db->group_start();
                if ($this->db->field_exists('created_at', 'sales')) {
                    $this->db->where('DATE(sales.created_at) >=', $start_date);
                    $this->db->where('DATE(sales.created_at) <=', $end_date);
                }
                $this->db->or_group_start();
                    $this->db->where('DATE(stand_sessions.closed_at) >=', $start_date);
                    $this->db->where('DATE(stand_sessions.closed_at) <=', $end_date);
                $this->db->group_end();
                $this->db->group_end();
            } elseif ($this->db->field_exists('created_at', 'sales')) {
                $this->db->where('DATE(sales.created_at) >=', $start_date);
                $this->db->where('DATE(sales.created_at) <=', $end_date);
            }
            $sales_rows = $this->db->get()->result_array();

            foreach ($sales_rows as $s) {
                $amount = (int)$s['total_amount'];
                $total_revenue   += $amount;
                $offline_revenue += $amount;
                $total_orders++;

                $method = strtolower($s['payment_method'] ?? 'cash');
                if ($method === 'cash' || $method === 'tunai' || $method === '') {
                    $cash_revenue += $amount;
                } else {
                    $qris_revenue += $amount;
                }
            }
        }

        // 3. Hitung Pengeluaran
        $total_expenses = 0;
        if ($this->db->table_exists('expenses')) {
            $this->db->select_sum('amount');
            if ($this->db->field_exists('created_at', 'expenses')) {
                $this->db->where('DATE(created_at) >=', $start_date);
                $this->db->where('DATE(created_at) <=', $end_date);
            } elseif ($this->db->field_exists('date', 'expenses')) {
                $this->db->where('DATE(date) >=', $start_date);
                $this->db->where('DATE(date) <=', $end_date);
            }
            $exp = $this->db->get('expenses')->row()->amount;
            $total_expenses = $exp ? (int)$exp : 0;
        }

        // 4. Hitung Total Risol Terjual (Online + POS Stand)
        $this->db->select_sum('order_items.quantity');
        $this->db->from('order_items');
        $this->db->join('orders', 'orders.id = order_items.order_id');
        $this->db->where('DATE(orders.created_at) >=', $start_date);
        $this->db->where('DATE(orders.created_at) <=', $end_date);
        $this->db->where_not_in('orders.order_status', ['cancelled', 'batal']);
        if ($this->db->table_exists('sales') && $this->db->field_exists('order_type', 'orders')) {
            $this->db->where('orders.order_type', 'online');
        }
        $sold_online = (int)($this->db->get()->row()->quantity ?? 0);

        $sold_pos = 0;
        if ($this->db->table_exists('stand_stock')) {
            $this->db->select_sum('stand_stock.quantity_sold');
            $this->db->from('stand_stock');
            $this->db->join('stand_sessions', 'stand_sessions.id = stand_stock.stand_session_id');
            $this->db->where('DATE(stand_sessions.opened_at) >=', $start_date);
            $this->db->where('DATE(stand_sessions.opened_at) <=', $end_date);
            $sold_pos = (int)($this->db->get()->row()->quantity_sold ?? 0);
        }

        $total_sold = $sold_online + $sold_pos;
        $net_profit = $total_revenue - $total_expenses;

        return [
            'total_sales'      => $total_revenue,
            'total_revenue'    => $total_revenue,
            'pemasukan'        => $total_revenue,
            'online_revenue'   => $online_revenue,
            'offline_revenue'  => $offline_revenue,
            'cash_revenue'     => $cash_revenue,
            'qris_revenue'     => $qris_revenue,
            'transfer_revenue' => $qris_revenue,
            'total_expenses'   => $total_expenses,
            'pengeluaran'      => $total_expenses,
            'net_profit'       => $net_profit,
            'laba_bersih'      => $net_profit,
            'total_orders'     => $total_orders,
            'items_sold'       => $total_sold,
            'total_sold'       => $total_sold
        ];
    }

    public function get_top_products($start_date, $end_date) {
        $products = $this->db->get('products')->result_array();
        $result = [];

        foreach ($products as $p) {
            // Terjual Online
            $this->db->select_sum('order_items.quantity');
            $this->db->from('order_items');
            $this->db->join('orders', 'orders.id = order_items.order_id');
            $this->db->where('order_items.product_id', $p['id']);
            $this->db->where('DATE(orders.created_at) >=', $start_date);
            $this->db->where('DATE(orders.created_at) <=', $end_date);
            $this->db->where_not_in('orders.order_status', ['cancelled', 'batal']);
            if ($this->db->table_exists('sales') && $this->db->field_exists('order_type', 'orders')) {
                $this->db->where('orders.order_type', 'online');
            }
            $qty_online = (int)($this->db->get()->row()->quantity ?? 0);

            // Terjual POS Stand
            $qty_pos = 0;
            if ($this->db->table_exists('stand_stock')) {
                $this->db->select_sum('stand_stock.quantity_sold');
                $this->db->from('stand_stock');
                $this->db->join('stand_sessions', 'stand_sessions.id = stand_stock.stand_session_id');
                $this->db->where('stand_stock.product_id', $p['id']);
                $this->db->where('DATE(stand_sessions.opened_at) >=', $start_date);
                $this->db->where('DATE(stand_sessions.opened_at) <=', $end_date);
                $qty_pos = (int)($this->db->get()->row()->quantity_sold ?? 0);
            }

            $total_qty = $qty_online + $qty_pos;
            if ($total_qty > 0) {
                $result[] = [
                    'name'          => $p['name'],
                    'variant'       => $p['variant'] ?? '',
                    'is_spicy'      => $p['is_spicy'] ?? 0,
                    'total_qty'     => $total_qty,
                    'total_sold'    => $total_qty,
                    'total_revenue' => $total_qty * (int)$p['price']
                ];
            }
        }

        usort($result, function($a, $b) {
            return $b['total_qty'] - $a['total_qty'];
        });

        return $result;
    }
}