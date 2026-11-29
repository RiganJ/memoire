(() => {
    const endpoint = document.querySelector('meta[name="rsvp-endpoint"]')?.content;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    const guestName = document.querySelector('meta[name="invitation-guest-name"]')?.content;

    if (!endpoint) {
        return;
    }

    const attendanceValue = (value) => {
        const normalized = String(value || '').toLowerCase();

        if (/attending|\byes\b|hadir|joyfully|senang hati/.test(normalized)) {
            return 'attending';
        }

        if (/declined|not_attending|\bno\b|tidak hadir|cannot|unable|maaf/.test(normalized)) {
            return 'declined';
        }

        return null;
    };

    const fieldValue = (data, names) => names.map((name) => data.get(name)).find((value) => value !== null && value !== '');

    const isResponseForm = (form) => {
        const identifier = `${form.id} ${form.className}`.toLowerCase();

        return identifier.includes('rsvp')
            || identifier.includes('wish')
            || form.closest('.reply-card') !== null
            || form.closest('.love-wishes') !== null
            || form.querySelector('[name="attendance"], [name="wish"]') !== null;
    };

    const showServerFeedback = (form, message, isError = false) => {
        const feedback = form.closest('.reply-card')?.querySelector('.reply-feedback')
            || form.closest('.love-wishes')?.querySelector('.love-notice');

        if (!feedback) {
            return;
        }

        feedback.textContent = message;
        feedback.dataset.serverStatus = isError ? 'error' : 'success';
    };

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !isResponseForm(form)) {
            return;
        }

        const data = new FormData(form);
        const attendance = attendanceValue(fieldValue(data, ['attendance', 'attend', 'status']));
        const message = fieldValue(data, ['message', 'wish', 'wishes', 'note']);
        const guestCount = fieldValue(data, ['guest_count', 'guests', 'party_size']);

        if (!attendance && !String(message || '').trim()) {
            return;
        }

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                body: JSON.stringify({
                    attendance,
                    guest_count: guestCount ? Number.parseInt(guestCount, 10) : null,
                    message: String(message || '').trim() || null,
                }),
            });

            if (!response.ok) {
                throw new Error('Respons server tidak berhasil.');
            }

            showServerFeedback(
                form,
                attendance
                    ? 'Konfirmasi kehadiran berhasil dikirim kepada pengantin.'
                    : 'Terima kasih, ucapanmu berhasil dikirim kepada pengantin.',
            );
        } catch {
            showServerFeedback(form, 'Belum dapat terhubung ke server. Periksa koneksi lalu kirim kembali.', true);
        }
    }, { capture: true });

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('form').forEach((form) => {
            if (!isResponseForm(form)) {
                return;
            }

            const nameInput = form.querySelector('[name="guest_name"], [name="name"]');
            if (nameInput && guestName) {
                nameInput.value = guestName;
                nameInput.readOnly = true;
            }
        });
    });
})();
