<div class="container-fluid py-4 px-3 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-0">Stok Stand Aktif</h4>
            <small class="text-muted">Buka: <?= date('H:i', strtotime($active_session['opened_at'])); ?> WIB</small>
        </div>
        <a href="<?= base_url('cashier/sales'); ?>" class="btn btn-sm btn-brand text-white rounded-pill px-3">
            <i class="fas fa-cash-register me-1"></i> Kasir
        </a>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-muted">
                        <tr>
                            <th class="ps-3 border-0">Menu Risol</th>
                            <th class="text-center border-0">Bawa</th>
                            <th class="text-center border-0">Terjual</th>
                            <th class="pe-3 text-center border-0">Sisa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stand_stock)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">Tidak ada data stok pada sesi ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($stand_stock as $item): ?>
                                <?php 
                                    $sisa = (int)($item['quantity_remaining'] ?? 0);
                                    $bawa = (int)($item['quantity_opened'] ?? 0);
                                    $terjual = (int)($item['quantity_sold'] ?? ($bawa - $sisa));
                                ?>
                                <tr>
                                    <td class="ps-3 py-3">
                                        <span class="fw-bold d-block text-dark"><?= $item['name']; ?></span>
                                        <small class="text-muted"><?= !empty($item['is_spicy']) ? '🌶 ' : ''; ?><?= $item['variant']; ?></small>
                                    </td>
                                    <td class="text-center text-muted"><?= $bawa; ?></td>
                                    <td class="text-center text-primary fw-semibold"><?= $terjual; ?></td>
                                    <td class="pe-3 text-center">
                                        <span class="badge <?= $sisa <= 3 ? 'bg-danger' : 'bg-success'; ?> rounded-pill px-3">
                                            <?= $sisa; ?> pcs
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>