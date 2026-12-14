/**
 * Interaksi UI ringan untuk SIKEU (ringkasan tagihan dinamis & auto-dismiss notifikasi).
 */
document.addEventListener('DOMContentLoaded', () => {
    // Tutup alert manual atau otomatis
    document.querySelectorAll('.alert').forEach((alertEl) => {
        const closeBtn = alertEl.querySelector('.alert-close');
        const dismiss = () => {
            alertEl.classList.add('is-hiding');
            setTimeout(() => alertEl.remove(), 260);
        };

        if (closeBtn) {
            closeBtn.addEventListener('click', dismiss);
        }

        const delay = Number(alertEl.getAttribute('data-auto-dismiss') || 0);
        if (delay > 0) {
            setTimeout(dismiss, delay);
        }
    });

    // Update dinamis informasi tagihan pada halaman pembayaran.php
    const tagihanSelect = document.getElementById('tagihan_id');
    const nominalInput = document.getElementById('jumlah');
    const summaryTotal = document.getElementById('summary-total-tagihan');
    const summaryPaid = document.getElementById('summary-total-pembayaran');
    const summarySisa = document.getElementById('summary-sisa-tagihan');
    const maxHint = document.getElementById('max-nominal-hint');
    const fillFullBtn = document.getElementById('btn-fill-full');

    const formatRupiah = (angka) => {
        const num = Number.isFinite(angka) ? Math.max(0, Math.trunc(angka)) : 0;
        return 'Rp ' + num.toLocaleString('id-ID');
    };

    if (tagihanSelect && summaryTotal && summaryPaid && summarySisa) {
        const syncSelectedBill = () => {
            const option = tagihanSelect.options[tagihanSelect.selectedIndex];
            if (!option || !option.value) {
                summaryTotal.textContent = 'Rp 0';
                summaryPaid.textContent = 'Rp 0';
                summarySisa.textContent = 'Rp 0';
                if (nominalInput) {
                    nominalInput.removeAttribute('max');
                }
                if (maxHint) {
                    maxHint.textContent = 'Pilih tagihan terlebih dahulu.';
                }
                return;
            }

            const total = Number(option.dataset.total || 0);
            const paid = Number(option.dataset.paid || 0);
            const sisa = Number(option.dataset.sisa || 0);

            summaryTotal.textContent = formatRupiah(total);
            summaryPaid.textContent = formatRupiah(paid);
            summarySisa.textContent = formatRupiah(sisa);

            if (nominalInput) {
                nominalInput.min = '1';
                nominalInput.max = String(sisa);
            }
            if (maxHint) {
                maxHint.textContent = `Maksimal pembayaran saat ini: ${formatRupiah(sisa)}`;
            }
            if (fillFullBtn) {
                fillFullBtn.dataset.sisa = String(sisa);
            }
        };

        tagihanSelect.addEventListener('change', syncSelectedBill);
        syncSelectedBill();

        if (fillFullBtn && nominalInput) {
            fillFullBtn.addEventListener('click', () => {
                const sisa = Number(fillFullBtn.dataset.sisa || 0);
                if (sisa > 0) {
                    nominalInput.value = String(sisa);
                    nominalInput.focus();
                }
            });
        }
    }
});
