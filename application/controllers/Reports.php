<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_model extends CI_Model {
        
public function __construct() {
        parent::__construct();
        if (!$this->session->userdata('user_id') || $this->session->userdata('role') !== 'admin') {
            redirect('login');
        }
        // Pastikan kedua model ini dimuat
        $this->load->model('Stock_model');
        $this->load->model('Stand_model'); 
        if (!$this->session->userdata('user_id') || $this->session->userdata('role') !== 'admin') {
            $this->session->set_flashdata('error', 'Akses ditolak! Silakan login sebagai Admin.');
            redirect('login');
            exit;
        }
        $this->output->set_header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $this->output->set_header('Pragma: no-cache');
    }

    public function get_financial_summary($start_date, $end_date) {
        // 1. Ambil SEMUA pesanan (Online + Offline) dalam rentang tanggal, kecuali batal
        $this->db->where('DATE(created_at) >=', $start_date);
        $this->db->where('DATE(created_at) <=', $end_date);
        $this->db->where_not_in('order_status', ['cancelled', 'batal']);
        $orders = $this->db->get('orders')->result_array();

        $total_revenue   = 0;
        $online_revenue  = 0;
        $offline_revenue = 0;
        $cash_revenue    = 0;
        $qris_revenue    = 0;

        foreach ($orders as $o) {
            $amount = (int)$o['total_amount'];
            $total_revenue += $amount;

            // Pisahkan omzet Online vs Offline
            if (isset($o['order_type']) && strtolower($o['order_type']) === 'online') {
                $online_revenue += $amount;
            } else {
                $offline_revenue += $amount;
            }

            // Pisahkan metode bayar Cash vs Non-Tunai (QRIS/Transfer)
            $method = strtolower($o['payment_method'] ?? 'cash');
            if ($method === 'cash' || $method === 'tunai') {
                $cash_revenue += $amount;
            } else {
                $qris_revenue += $amount;
            }
        }

        // 2. Hitung Total Pengeluaran pada periode yang sama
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

        // 3. Hitung Total Risol Terjual (Online + Offline)
        $this->db->select_sum('order_items.quantity');
        $this->db->from('order_items');
        $this->db->join('orders', 'orders.id = order_items.order_id');
        $this->db->where('DATE(orders.created_at) >=', $start_date);
        $this->db->where('DATE(orders.created_at) <=', $end_date);
        $this->db->where_not_in('orders.order_status', ['cancelled', 'batal']);
        $sold = $this->db->get()->row()->quantity;
        $total_sold = $sold ? (int)$sold : 0;

        $net_profit = $total_revenue - $total_expenses;

        // Mengembalikan key lengkap agar cocok dengan variabel di view reports/index.php
        return [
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
            'total_orders'     => count($orders),
            'total_sold'       => $total_sold
        ];
    }

    public function get_top_products($start_date, $end_date) {
        $this->db->select('products.name, products.variant, SUM(order_items.quantity) as total_sold, SUM(order_items.quantity * order_items.price) as total_revenue');
        $this->db->from('order_items');
        $this->db->join('orders', 'orders.id = order_items.order_id');
        $this->db->join('products', 'products.id = order_items.product_id', 'left');
        $this->db->where('DATE(orders.created_at) >=', $start_date);
        $this->db->where('DATE(orders.created_at) <=', $end_date);
        $this->db->where_not_in('orders.order_status', ['cancelled', 'batal']);
        $this->db->group_by('order_items.product_id');
        $this->db->order_by('total_sold', 'DESC');
        return $this->db->get()->result_array();
    }
}