<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Admin extends CI_Controller {

public function index() {
    $this->dashboard();
}

public function dashboard() {
    $data['title'] = 'Dashboard Admin - RisolKu';
    $today = date('Y-m-d');

    // 1. Total Penjualan Hari Ini (Online + Offline, kecuali batal)
    $this->db->select_sum('total_amount');
    $this->db->where('DATE(created_at)', $today);
    $this->db->where_not_in('order_status', ['cancelled', 'batal']);
    $penjualan = $this->db->get('orders')->row()->total_amount;
    $data['penjualan_hari_ini'] = $penjualan ? (int)$penjualan : 0;

    // 2. Total Pcs Risol Terjual Hari Ini
    $this->db->select_sum('order_items.quantity');
    $this->db->from('order_items');
    $this->db->join('orders', 'orders.id = order_items.order_id');
    $this->db->where('DATE(orders.created_at)', $today);
    $this->db->where_not_in('orders.order_status', ['cancelled', 'batal']);
    $risol = $this->db->get()->row()->quantity;
    $data['risol_terjual'] = $risol ? (int)$risol : 0;

    // 3. Total Stok Beku (Pusat)
    $beku = $this->db->select_sum('stock_frozen')->get('products')->row()->stock_frozen;
    $data['stok_beku'] = $beku ? (int)$beku : 0;

    // 4. Total Stok Stand (Cabang - cek dari stand aktif, fallback ke tabel products)
    $stok_stand = 0;
    if ($this->db->table_exists('stand_session_items')) {
        $this->db->select_sum('stand_session_items.remaining_stock');
        $this->db->from('stand_session_items');
        $this->db->join('stand_sessions', 'stand_sessions.id = stand_session_items.stand_session_id');
        $this->db->where('stand_sessions.status', 'open');
        $res_stand = $this->db->get()->row()->remaining_stock;
        $stok_stand = $res_stand ? (int)$res_stand : 0;
    }
    if ($stok_stand === 0 && $this->db->field_exists('stock_stand', 'products')) {
        $res_prod = $this->db->select_sum('stock_stand')->get('products')->row()->stock_stand;
        $stok_stand = $res_prod ? (int)$res_prod : 0;
    }
    $data['stok_stand'] = $stok_stand;

    // 5. Pengeluaran & Pendapatan Bersih Hari Ini
    $data['pengeluaran_hari_ini'] = 0;
    if ($this->db->table_exists('expenses')) {
        $this->db->select_sum('amount');
        if ($this->db->field_exists('created_at', 'expenses')) {
            $this->db->where('DATE(created_at)', $today);
        } elseif ($this->db->field_exists('date', 'expenses')) {
            $this->db->where('DATE(date)', $today);
        }
        $pengeluaran = $this->db->get('expenses')->row()->amount;
        $data['pengeluaran_hari_ini'] = $pengeluaran ? (int)$pengeluaran : 0;
    }
    $data['laba_bersih'] = $data['penjualan_hari_ini'] - $data['pengeluaran_hari_ini'];

    // 6. Stand Hari Ini
    $this->db->where('DATE(opened_at)', $today);
    $this->db->order_by('opened_at', 'DESC');
    $data['stand_hari_ini'] = $this->db->get('stand_sessions')->result_array();

    $this->load->view('templates/header', $data);
    $this->load->view('templates/navbar');
    $this->load->view('admin/dashboard', $data);
    $this->load->view('templates/footer');
}
}