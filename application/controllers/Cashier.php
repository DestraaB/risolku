<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Cashier extends CI_Controller {

public function __construct() {
        parent::__construct();
        if (!$this->session->userdata('user_id') || $this->session->userdata('role') !== 'kasir') {
            $this->session->set_flashdata('error', 'Akses ditolak! Silakan login sebagai Kasir.');
            redirect('login');
            exit;
        }

        // Cegah halaman terbuka lewat tombol Back browser setelah logout
        $this->output->set_header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $this->output->set_header('Pragma: no-cache');

        $this->load->model('Stand_model');
        $this->load->model('Stock_model');
    }

    public function index() {
        $data['title'] = 'Dashboard Kasir - RisolKu';
        
        // --- TARIK DATA USER DARI DATABASE ---
        $user_id = $this->session->userdata('user_id');
        $this->db->where('id', $user_id);
        $data['user'] = $this->db->get('users')->row_array();

        // --- TARIK STATUS STAND ---
        $data['active_session'] = $this->Stand_model->get_active_session($user_id);

        // --- LOAD TAMPILAN ---
        $this->load->view('templates/header', $data);
        $this->load->view('templates/navbar');
        $this->load->view('cashier/dashboard', $data);
        $this->load->view('templates/footer');
    }

    public function dashboard() {
        $data['title'] = 'Kasir - RisolKu';
        $data['active_session'] = $this->Stand_model->get_active_session($this->session->userdata('user_id'));
        
        $this->load->view('templates/header', $data);
        $this->load->view('cashier/dashboard', $data);
        $this->load->view('templates/cashier_nav');
        $this->load->view('templates/footer');
    }

    public function open_stand() {
        if ($this->Stand_model->get_active_session($this->session->userdata('user_id'))) {
            redirect('cashier/dashboard');
        }

        $data['title'] = 'Buka Stand - RisolKu';
        $data['products'] = $this->Stock_model->get_all_products();

        $this->load->view('templates/header', $data);
        $this->load->view('cashier/open_stand', $data);
        $this->load->view('templates/footer');
    }

    public function process_open_stand() {
        $items = $this->input->post('qty');
        $has_items = false;

        foreach ($items as $qty) {
            if ($qty > 0) $has_items = true;
        }

        if ($has_items) {
            $this->Stand_model->open_stand($this->session->userdata('user_id'), $items);
            $this->session->set_flashdata('success', '✓ Stand berhasil dibuka. Selamat berjualan!');
            redirect('cashier/sales');
        } else {
            $this->session->set_flashdata('error', 'Anda harus membawa minimal 1 produk.');
            redirect('cashier/open');
        }
    }

    // --- FITUR TUTUP STAND & REKAP ---
    public function close() {
        $data['title'] = 'Tutup Stand - RisolKu';
        $user_id = $this->session->userdata('user_id');

        $data['active_session'] = $this->Stand_model->get_active_session($user_id);

        if (!$data['active_session']) {
            $this->session->set_flashdata('error', 'Stand sudah ditutup atau belum dibuka.');
            redirect('cashier');
        }

        $data['sales'] = $this->Stand_model->get_sales_summary($data['active_session']['id']);

        $this->load->view('templates/header', $data);
        $this->load->view('templates/navbar');
        $this->load->view('cashier/close', $data);
        $this->load->view('templates/footer');
    }

    public function process_close() {
        $user_id = $this->session->userdata('user_id');
        $active_session = $this->Stand_model->get_active_session($user_id);

        if ($active_session) {
            $actual_cash = str_replace('.', '', $this->input->post('actual_cash', TRUE));
            $notes = $this->input->post('closing_notes', TRUE);
            
            $this->Stand_model->close_session($active_session['id'], $actual_cash, $notes);
            
            $this->session->set_flashdata('success', 'Stand berhasil ditutup! Terima kasih atas kerja keras hari ini.');
        }
        redirect('cashier');
    }

    public function sales() {
        $data['title'] = 'Penjualan - RisolKu';
        $data['active_session'] = $this->Stand_model->get_active_session($this->session->userdata('user_id'));
        
        if (!$data['active_session']) {
            $this->session->set_flashdata('error', 'Silakan buka stand terlebih dahulu.');
            redirect('cashier/dashboard');
        }

        $data['stand_stock'] = $this->Stand_model->get_active_stand_stock($data['active_session']['id']);

        $this->load->view('templates/header', $data);
        $this->load->view('cashier/sales', $data);
        $this->load->view('templates/cashier_nav');
        $this->load->view('templates/footer');
    }

    public function process_sale() {
        $items = $this->input->post('items');
        $total_amount = $this->input->post('total_amount');
        
        if (empty($items)) {
            $this->session->set_flashdata('error', 'Keranjang masih kosong!');
            redirect('cashier/sales');
        }

        $user_id = $this->session->userdata('user_id');
        $active_session = $this->Stand_model->get_active_session($user_id);
        
        if ($active_session) {
            $this->load->model('Sale_model');
            $this->Sale_model->process_sale($active_session['id'], $items, $total_amount);
            $this->session->set_flashdata('success', '✓ Pembayaran berhasil dicatat!');
            $this->session->set_flashdata('play_cekring', TRUE);
        } else {
            $this->session->set_flashdata('error', 'Sesi stand tidak ditemukan!');
        }
        
        redirect('cashier/sales');
    }

    // --- FITUR PESANAN MASUK (ONLINE) UNTUK KASIR ---
    public function orders() {
        $data['title'] = 'Pesanan Masuk - RisolKu';
        
        $this->db->select('orders.*, customers.name, customers.phone');
        $this->db->from('orders');
        $this->db->join('customers', 'customers.id = orders.customer_id');
        $this->db->where('orders.order_type', 'online');
        $this->db->where('DATE(orders.created_at)', date('Y-m-d'));
        $this->db->order_by("FIELD(orders.order_status, 'pending', 'confirmed', 'processing', 'ready', 'completed', 'cancelled')");
        $this->db->order_by('orders.created_at', 'DESC');
        $data['orders'] = $this->db->get()->result_array();

        $this->load->model('Order_model');
        foreach ($data['orders'] as &$order) {
            $order['items'] = $this->Order_model->get_order_items($order['id']);
        }

        $this->load->view('templates/header', $data);
        $this->load->view('templates/navbar');
        $this->load->view('cashier/orders', $data);
        $this->load->view('templates/footer');
    }

    // --- FUNGSI TOMBOL 1-KLIK (UPDATE STATUS) ---
    public function update_order_status($order_id, $new_status) {
        $this->db->where('id', $order_id);
        $this->db->update('orders', ['order_status' => $new_status]);
        
        $this->session->set_flashdata('success', 'Status pesanan berhasil diperbarui!');
        redirect('cashier/orders');
    }
    public function stock() {
        $data['title'] = 'Stok Stand - RisolKu';
        $user_id = $this->session->userdata('user_id');
        $data['active_session'] = $this->Stand_model->get_active_session($user_id);

        if (!$data['active_session']) {
            $this->session->set_flashdata('error', 'Silakan buka stand terlebih dahulu untuk melihat stok.');
            redirect('cashier/dashboard');
        }

        $data['stand_stock'] = $this->Stand_model->get_active_stand_stock($data['active_session']['id']);

        $this->load->view('templates/header', $data);
        $this->load->view('cashier/stock', $data);
        $this->load->view('templates/cashier_nav');
        $this->load->view('templates/footer');
    }
}