<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Admin extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('session');
        $this->load->helper('url');

        // Blokir akses jika belum login atau role bukan admin
        if (!$this->session->userdata('user_id') || $this->session->userdata('role') !== 'admin') {
            $this->session->set_flashdata('error', 'Akses ditolak! Silakan login sebagai Admin.');
            redirect('login');
            exit;
        }

        // Cegah halaman terbuka lewat tombol Back browser setelah logout
        $this->output->set_header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $this->output->set_header('Pragma: no-cache');
    }

    public function index() {
        $this->dashboard();
    }

    public function dashboard() {
        $data['title'] = 'Dashboard Admin - RisolKu';
        $today = date('Y-m-d');

        // 1A. Penjualan dari Pesanan Online (tabel orders)
        $this->db->select_sum('total_amount');
        $this->db->where('DATE(created_at)', $today);
        $this->db->where_not_in('order_status', ['cancelled', 'batal']);
        if ($this->db->table_exists('sales') && $this->db->field_exists('order_type', 'orders')) {
            $this->db->where('order_type', 'online');
        }
        $online_sales = $this->db->get('orders')->row()->total_amount;
        $total_online = $online_sales ? (int)$online_sales : 0;

        // 1B. Penjualan dari POS Kasir / Stand (tabel sales)
        $total_pos = 0;
        if ($this->db->table_exists('sales')) {
            $this->db->select_sum('sales.total_amount');
            $this->db->from('sales');
            if ($this->db->field_exists('stand_session_id', 'sales')) {
                $this->db->join('stand_sessions', 'stand_sessions.id = sales.stand_session_id', 'left');
                $this->db->group_start();
                if ($this->db->field_exists('created_at', 'sales')) {
                    $this->db->where('DATE(sales.created_at)', $today);
                }
                $this->db->or_where('DATE(stand_sessions.opened_at)', $today);
                $this->db->or_where('DATE(stand_sessions.closed_at)', $today);
                $this->db->group_end();
            } elseif ($this->db->field_exists('created_at', 'sales')) {
                $this->db->where('DATE(sales.created_at)', $today);
            }
            $pos_res = $this->db->get()->row()->total_amount;
            $total_pos = $pos_res ? (int)$pos_res : 0;
        }

        $data['penjualan_hari_ini'] = $total_online + $total_pos;

        // 2A. Risol Terjual dari Pesanan Online (order_items)
        $this->db->select_sum('order_items.quantity');
        $this->db->from('order_items');
        $this->db->join('orders', 'orders.id = order_items.order_id');
        $this->db->where('DATE(orders.created_at)', $today);
        $this->db->where_not_in('orders.order_status', ['cancelled', 'batal']);
        if ($this->db->table_exists('sales') && $this->db->field_exists('order_type', 'orders')) {
            $this->db->where('orders.order_type', 'online');
        }
        $risol_online = $this->db->get()->row()->quantity;

        // 2B. Risol Terjual dari POS Stand (stand_stock)
        $risol_pos = 0;
        if ($this->db->table_exists('stand_stock')) {
            $this->db->select_sum('stand_stock.quantity_sold');
            $this->db->from('stand_stock');
            $this->db->join('stand_sessions', 'stand_sessions.id = stand_stock.stand_session_id');
            $this->db->group_start();
            $this->db->where('DATE(stand_sessions.opened_at)', $today);
            $this->db->or_where('DATE(stand_sessions.closed_at)', $today);
            $this->db->group_end();
            $risol_pos = $this->db->get()->row()->quantity_sold;
        }

        $data['risol_terjual'] = (int)($risol_online ?? 0) + (int)($risol_pos ?? 0);

        // 3. Total Stok Beku (Pusat)
        $beku = $this->db->select_sum('stock_frozen')->get('products')->row()->stock_frozen;
        $data['stok_beku'] = $beku ? (int)$beku : 0;

        // 4. Total Stok Stand (Cabang yang masih buka)
        $stok_stand = 0;
        if ($this->db->table_exists('stand_stock')) {
            $this->db->select_sum('stand_stock.quantity_remaining');
            $this->db->from('stand_stock');
            $this->db->join('stand_sessions', 'stand_sessions.id = stand_stock.stand_session_id');
            $this->db->where('stand_sessions.status', 'open');
            $res_stand = $this->db->get()->row()->quantity_remaining;
            $stok_stand = $res_stand ? (int)$res_stand : 0;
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

        // 6. Stand Hari Ini (yang dibuka atau ditutup hari ini)
        $this->db->group_start();
        $this->db->where('DATE(opened_at)', $today);
        $this->db->or_where('DATE(closed_at)', $today);
        $this->db->group_end();
        $this->db->order_by('opened_at', 'DESC');
        $data['stand_hari_ini'] = $this->db->get('stand_sessions')->result_array();

        $this->load->view('templates/header', $data);
        $this->load->view('templates/navbar');
        $this->load->view('admin/dashboard', $data);
        $this->load->view('templates/footer');
    }
}