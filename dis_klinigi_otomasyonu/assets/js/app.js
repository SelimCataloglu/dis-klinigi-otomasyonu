/**
 * Diş Kliniği Otomasyonu - Etkileşimli Arayüz Betiği
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobil Navigasyon Aç/Kapat
    const navToggle = document.getElementById('navToggle');
    const mainNav = document.getElementById('mainNav');

    if (navToggle && mainNav) {
        navToggle.addEventListener('click', () => {
            const isOpen = mainNav.classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', String(isOpen));
        });
    }

    // 2. Silme / kritik işlemler için onay penceresi
    document.querySelectorAll('[data-confirm]').forEach((element) => {
        element.addEventListener('click', (event) => {
            const message = element.getAttribute('data-confirm') || 'Bu işlemi onaylıyor musunuz?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // 3. Kayıtlı Hastadan Hızlı Doldurma (index.php)
    const existingPatientSelect = document.getElementById('existingPatientSelect');
    const tcNoInput = document.getElementById('tc_no');
    const adSoyadInput = document.getElementById('ad_soyad');
    const telefonInput = document.getElementById('telefon');
    const mevcutHastaCheck = document.getElementById('mevcutHastaEkle');

    if (existingPatientSelect && tcNoInput && adSoyadInput && telefonInput) {
        existingPatientSelect.addEventListener('change', () => {
            const option = existingPatientSelect.options[existingPatientSelect.selectedIndex];
            if (!option || option.value === '') {
                tcNoInput.value = '';
                adSoyadInput.value = '';
                telefonInput.value = '';
                if (mevcutHastaCheck) {
                    mevcutHastaCheck.checked = false;
                }
                return;
            }

            tcNoInput.value = option.getAttribute('data-tc') || '';
            adSoyadInput.value = option.getAttribute('data-name') || '';
            telefonInput.value = option.getAttribute('data-phone') || '';
            if (mevcutHastaCheck) {
                mevcutHastaCheck.checked = true;
            }
        });
    }

    // 4. Seçilen Tarihteki Dolu Randevu Saatleri & Anlık Çakışma Uyarısı (index.php)
    const dateInput = document.getElementById('randevu_tarih');
    const timeInput = document.getElementById('randevu_saat');
    const busySlotsBox = document.getElementById('busySlotsBox');
    const slotConflictWarning = document.getElementById('slotConflictWarning');

    if (dateInput && busySlotsBox) {
        let busySlotsByDate = {};
        try {
            busySlotsByDate = JSON.parse(busySlotsBox.getAttribute('data-busy-slots') || '{}');
        } catch (err) {
            busySlotsByDate = {};
        }

        const timeToMinutes = (hhmm) => {
            const parts = String(hhmm || '').split(':');
            if (parts.length < 2) {
                return null;
            }
            const h = parseInt(parts[0], 10);
            const m = parseInt(parts[1], 10);
            if (Number.isNaN(h) || Number.isNaN(m)) {
                return null;
            }
            return h * 60 + m;
        };

        const renderBusySlots = () => {
            const selectedDate = dateInput.value;
            const slots = busySlotsByDate[selectedDate] || [];

            busySlotsBox.innerHTML = '';

            if (!selectedDate) {
                busySlotsBox.style.display = 'none';
                return;
            }

            busySlotsBox.style.display = 'block';

            if (slots.length === 0) {
                const okMsg = document.createElement('span');
                okMsg.className = 'busy-slots-empty';
                okMsg.textContent = 'Seçili tarihte aktif randevu bulunmuyor — tüm saatler müsait.';
                busySlotsBox.appendChild(okMsg);
            } else {
                const title = document.createElement('div');
                title.className = 'busy-slots-title';
                title.textContent = 'Bu tarihteki dolu saatler:';
                busySlotsBox.appendChild(title);

                const list = document.createElement('div');
                list.className = 'busy-slots-list';
                slots.forEach((slot) => {
                    const chip = document.createElement('span');
                    chip.className = 'busy-slot-chip';
                    chip.textContent = `${slot.time} · ${slot.patient}`;
                    list.appendChild(chip);
                });
                busySlotsBox.appendChild(list);
            }

            checkSlotConflict(slots);
        };

        const checkSlotConflict = (slots) => {
            if (!slotConflictWarning || !timeInput) {
                return;
            }
            const selectedMins = timeToMinutes(timeInput.value);
            if (selectedMins === null) {
                slotConflictWarning.style.display = 'none';
                return;
            }

            const conflict = slots.find((slot) => {
                const slotMins = timeToMinutes(slot.time);
                return slotMins !== null && Math.abs(slotMins - selectedMins) < 30;
            });

            if (conflict) {
                slotConflictWarning.textContent = `Dikkat: ${conflict.time} saatinde (${conflict.patient}) aktif randevu var. En az 30 dakika farklı bir saat seçin.`;
                slotConflictWarning.style.display = 'block';
            } else {
                slotConflictWarning.style.display = 'none';
            }
        };

        dateInput.addEventListener('change', renderBusySlots);
        if (timeInput) {
            timeInput.addEventListener('input', () => {
                const slots = busySlotsByDate[dateInput.value] || [];
                checkSlotConflict(slots);
            });
            timeInput.addEventListener('change', () => {
                const slots = busySlotsByDate[dateInput.value] || [];
                checkSlotConflict(slots);
            });
        }

        renderBusySlots();
    }

    // 5. FDI Diş Şeması Etkileşimi ve Dişe Göre Tablo Vurgulama/Filtreleme (tedavi.php)
    const toothButtons = document.querySelectorAll('.tooth-btn[data-tooth]');
    const disNoInput = document.getElementById('disNoInput');
    const disNoDisplay = document.getElementById('disNoDisplay');
    const disAdiDisplay = document.getElementById('disAdiDisplay');
    const filterByToothToggle = document.getElementById('filterByToothToggle');
    const filterToothLabel = document.getElementById('filterToothLabel');
    const toothRows = document.querySelectorAll('#patientTreatmentsTable tbody tr[data-tooth-row]');
    const toothFilterEmptyRow = document.getElementById('toothFilterEmptyRow');

    const updateToothTreatmentRows = (toothNo) => {
        if (filterToothLabel) {
            filterToothLabel.textContent = '#' + toothNo;
        }
        if (toothRows.length === 0) {
            return;
        }

        const onlySelected = Boolean(filterByToothToggle && filterByToothToggle.checked);
        let visibleCount = 0;

        toothRows.forEach((row) => {
            const rowTooth = row.getAttribute('data-tooth-row');
            const matches = rowTooth === String(toothNo);

            row.classList.toggle('is-tooth-highlighted', matches);
            row.style.display = (!onlySelected || matches) ? '' : 'none';
            if (!onlySelected || matches) {
                visibleCount++;
            }
        });

        if (toothFilterEmptyRow) {
            toothFilterEmptyRow.style.display = (onlySelected && visibleCount === 0) ? '' : 'none';
        }
    };

    if (toothButtons.length > 0 && disNoInput) {
        const selectTooth = (button) => {
            toothButtons.forEach((btn) => btn.classList.remove('is-selected'));
            button.classList.add('is-selected');

            const toothNo = button.getAttribute('data-tooth') || '';
            const toothName = button.getAttribute('data-tooth-name') || '';

            disNoInput.value = toothNo;
            if (disNoDisplay) {
                disNoDisplay.textContent = '#' + toothNo;
            }
            if (disAdiDisplay) {
                disAdiDisplay.textContent = toothName;
            }

            updateToothTreatmentRows(toothNo);
        };

        toothButtons.forEach((button) => {
            button.addEventListener('click', () => selectTooth(button));
        });

        if (filterByToothToggle) {
            filterByToothToggle.addEventListener('change', () => {
                updateToothTreatmentRows(disNoInput.value);
            });
        }
    }

    // 6. İşlem Türüne Göre Varsayılan Ücret Önerisi (tedavi.php)
    const islemSelect = document.getElementById('islemTuruSelect');
    const ucretInput = document.getElementById('ucretInput');

    if (islemSelect && ucretInput) {
        let userEditedFee = false;

        ucretInput.addEventListener('input', () => {
            userEditedFee = true;
        });

        islemSelect.addEventListener('change', () => {
            const selectedOption = islemSelect.options[islemSelect.selectedIndex];
            const suggestedFee = selectedOption ? selectedOption.getAttribute('data-price') : null;

            if (suggestedFee && (!userEditedFee || ucretInput.value === '')) {
                ucretInput.value = suggestedFee;
            }
        });
    }

    // 7. Hasta Seçimi Değiştiğinde Sayfayı Seçili Hastayla Güncelle (tedavi.php)
    const patientSwitcher = document.getElementById('patientSwitcher');
    if (patientSwitcher) {
        patientSwitcher.addEventListener('change', () => {
            const patientId = patientSwitcher.value;
            if (patientId) {
                window.location.href = 'tedavi.php?hasta_id=' + encodeURIComponent(patientId);
            }
        });
    }
});
