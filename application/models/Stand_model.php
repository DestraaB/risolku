<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Stand_model extends CI_Model {

    // Cek apakah kasir sedang memiliki stand yang 'open'
    public function get_active_session($user_id) {
        return $this->db->get_where('stand_sessions', [
            'user_id' => $user_id,
            'status' => 'open'
        ])->row_array();
    }

    // Proses Buka Stand
    public function open_stand($user_id, $items) {
        $this->db->trans_start(); // Mulai Transaksi

        // 1. Buat sesi stand
        $this->db->insert('stand_sessions', [
            'user_id' => $user_id,
            'opened_at' => date('Y-m-d H:i:s'),
            'status' => 'open'
        ]);
        $session_id = $this->db->insert_id();

        // 2. Looping setiap produk yang dibawa
        foreach ($items as $product_id => $qty) {
            if ($qty > 0) {
                // Kurangi stok beku
                $this->db->set('stock_frozen', 'stock_frozen - ' . (int)$qty, FALSE);
                $this->db->where('id', $product_id);
                $this->db->update('products');

                // Masukkan ke stok stand
                $this->db->insert('stand_stock', [
                    'stand_session_id' => $session_id,
                    'product_id' => $product_id,
                    'quantity_opened' => $qty,
                    'quantity_remaining' => $qty
                ]);

                // Catat ke log pergerakan stok
                $this->db->insert('stock_movements', [
                    'product_id' => $product_id,
                    'type' => 'OUT',
                    'quantity' => $qty,
                    'source' => 'stand',
                    'reference_id' => $session_id,
                    'description' => 'Dibawa ke stand',
                    'created_by' => $user_id
                ]);
            }
        }

        $this->db->trans_complete(); // Selesai Transaksi
        return $this->db->trans_status();
    }

    // Ambil data stok stand yang sedang aktif (Untuk kasir jualan)
    public function get_active_stand_stock($session_id) {
        $this->db->select('ss.*, p.name, p.variant, p.price, p.is_spicy');
        $this->db->from('stand_stock ss');
        $this->db->join('products p', 'ss.product_id = p.id');
        $this->db->where('ss.stand_session_id', $session_id);
        return $this->db->get()->result_array();
    }

    // Menghitung ringkasan jualan hari ini (Fungsi yang tadi error/hilang)
    public function get_session_summary($session_id) {
        $this->db->select_sum('total_amount');
        $sales = $this->db->get_where('sales', ['stand_session_id' => $session_id])->row_array();
        
        $this->db->select('SUM(quantity_opened) as total_brought, SUM(quantity_sold) as total_sold, SUM(quantity_remaining) as total_remaining');
        $stock = $this->db->get_where('stand_stock', ['stand_session_id' => $session_id])->row_array();
        
        return [
            'total_sales' => $sales['total_amount'] ?? 0,
            'total_brought' => $stock['total_brought'] ?? 0,
            'total_sold' => $stock['total_sold'] ?? 0,
            'total_remaining' => $stock['total_remaining'] ?? 0
        ];
    }

    // Proses Tutup Stand & Kembalikan Sisa Stok ke Beku
    public function close_stand($session_id, $user_id) {
        $this->db->trans_start();
        
        // 1. Ubah status sesi
        $this->db->where('id', $session_id);
        $this->db->update('stand_sessions', ['status' => 'closed', 'closed_at' => date('Y-m-d H:i:s')]);
        
        // 2. Kembalikan sisa stok
        $remaining_stocks = $this->db->get_where('stand_stock', ['stand_session_id' => $session_id])->result_array();
        foreach ($remaining_stocks as $st) {
            if ($st['quantity_remaining'] > 0) {
                // Tambah kembali ke stock_frozen
                $this->db->set('stock_frozen', 'stock_frozen + ' . $st['quantity_remaining'], FALSE);
                $this->db->where('id', $st['product_id']);
                $this->db->update('products');
                
                // Nol-kan sisa stok di stand
                $this->db->set('quantity_returned', $st['quantity_remaining']);
                $this->db->set('quantity_remaining', 0);
                $this->db->where('id', $st['id']);
                $this->db->update('stand_stock');
                
                // Catat pengembalian
                $this->db->insert('stock_movements', [
                    'product_id' => $st['product_id'],
                    'type' => 'IN',
                    'quantity' => $st['quantity_remaining'],
                    'source' => 'stand_return',
                    'reference_id' => $session_id,
                    'description' => 'Sisa stand dikembalikan',
                    'created_by' => $user_id
                ]);
            }
        }
        $this->db->trans_complete();
        return $this->db->trans_status();
    }
// Menghitung total penjualan (Cash & Transfer) dari POS Offline (sales) + Online (orders)
    public function get_sales_summary($session_id) {
        $session = $this->db->get_where('stand_sessions', ['id' => $session_id])->row_array();
        $opened_at = $session ? $session['opened_at'] : date('Y-m-d 00:00:00');

        $summary = ['cash' => 0, 'transfer' => 0, 'total' => 0];
        $has_sales_rows = false;

        // 1. Ambil transaksi POS Offline dari tabel 'sales'
        if ($this->db->table_exists('sales')) {
            $offline_sales = $this->db->get_where('sales', ['stand_session_id' => $session_id])->result_array();
            if (!empty($offline_sales)) {
                $has_sales_rows = true;
                foreach ($offline_sales as $s) {
                    $amt = (int)($s['total_amount'] ?? 0);
                    $method = strtolower($s['payment_method'] ?? 'cash');
                    if ($method === 'cash' || $method === 'tunai' || $method === '') {
                        $summary['cash'] += $amt;
                    } else {
                        $summary['transfer'] += $amt;
                    }
                    $summary['total'] += $amt;
                }
            }
        }

        // 2. Ambil pesanan dari tabel 'orders' sejak stand dibuka (kecuali batal)
        if ($this->db->table_exists('orders')) {
            $this->db->where('created_at >=', $opened_at);
            $this->db->where_not_in('order_status', ['cancelled', 'batal']);
            if ($has_sales_rows && $this->db->field_exists('order_type', 'orders')) {
                $this->db->where('order_type', 'online');
            }
            $orders = $this->db->get('orders')->result_array();

            foreach ($orders as $o) {
                $amt = (int)($o['total_amount'] ?? 0);
                $method = strtolower($o['payment_method'] ?? 'cash');
                if ($method === 'cash' || $method === 'tunai') {
                    $summary['cash'] += $amt;
                } else {
                    $summary['transfer'] += $amt;
                }
                $summary['total'] += $amt;
            }
        }

        return $summary;
    }

    // --- EKSEKUSI PENUTUPAN STAND ---
    public function close_session($session_id, $actual_cash, $notes) {
        $this->db->trans_start();

        $data = [
            'status'        => 'closed',
            'closed_at'     => date('Y-m-d H:i:s'),
            'actual_cash'   => $actual_cash,
            'closing_notes' => $notes
        ];
        $this->db->where('id', $session_id);
        $this->db->update('stand_sessions', $data);

        // Kembalikan sisa stok stand ke stok beku
        if ($this->db->table_exists('stand_stock')) {
            $remaining_stocks = $this->db->get_where('stand_stock', ['stand_session_id' => $session_id])->result_array();
            foreach ($remaining_stocks as $st) {
                if ((int)$st['quantity_remaining'] > 0) {
                    $this->db->set('stock_frozen', 'stock_frozen + ' . (int)$st['quantity_remaining'], FALSE);
                    $this->db->where('id', $st['product_id']);
                    $this->db->update('products');

                    $this->db->where('id', $st['id']);
                    $this->db->update('stand_stock', [
                        'quantity_returned'  => (int)$st['quantity_remaining'],
                        'quantity_remaining' => 0
                    ]);
                }
            }
        }

        $this->db->trans_complete();
        return $this->db->trans_status();
    }
    // Fungsi untuk mengecek stand yang sedang buka pada halaman Checkout Customer
    public function get_active_stands() {
        $this->db->where('status', 'open');
        return $this->db->get('stand_sessions')->result_array();
    }
}