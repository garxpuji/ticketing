<div id="closeLocation" hidden class="space-y-2 text-xs">
    <p class="font-semibold">Lokasi pelanggan (wajib)</p>
    <p class="gn-muted leading-relaxed">Bagikan lokasi saat berada di tempat pelanggan. Saat tiket ditutup, titik ini akan menggantikan lokasi pelanggan di peta.</p>
    <input type="hidden" name="latitude" disabled>
    <input type="hidden" name="longitude" disabled>
    <button type="button" id="shareLocation" class="gn-btn-secondary w-full min-h-[44px] px-3 py-2">
        <i class="fa-solid fa-location-crosshairs mr-1" aria-hidden="true"></i>
        <span>Bagikan lokasi saya</span>
    </button>
    <p id="locationFeedback" role="status" class="leading-relaxed break-words"></p>
    <a id="locationPreview" hidden target="_blank" rel="noopener noreferrer" class="underline">Periksa titik di Google Maps</a>
</div>
@push('scripts')
    <script>
        (() => {
            const panel = document.getElementById('closeLocation');
            const form = panel.closest('form');
            const { status, latitude, longitude } = form.elements;
            const share = document.getElementById('shareLocation');
            const feedback = document.getElementById('locationFeedback');
            const preview = document.getElementById('locationPreview');
            const submit = form.querySelector('button[type="submit"]');
            let attempt = 0;

            function resetLocation() {
                attempt++;
                panel.hidden = status.value !== 'close';
                submit.disabled = !panel.hidden;
                share.disabled = false;
                share.querySelector('span').textContent = 'Bagikan lokasi saya';
                latitude.disabled = longitude.disabled = true;
                latitude.value = longitude.value = '';
                preview.hidden = true;
                preview.removeAttribute('href');
                feedback.textContent = '';
            }

            status.addEventListener('change', resetLocation);
            window.addEventListener('pageshow', resetLocation);
            resetLocation();

            share.addEventListener('click', () => {
                resetLocation();
                if (!window.isSecureContext || !navigator.geolocation) {
                    feedback.textContent = 'Buka aplikasi lewat HTTPS di browser yang mendukung lokasi.';
                    return;
                }

                const current = attempt;
                share.disabled = true;
                feedback.textContent = 'Mencari lokasi perangkat...';
                navigator.geolocation.getCurrentPosition(({ coords }) => {
                    if (current !== attempt) return;
                    share.disabled = false;
                    if (coords.latitude === 0 && coords.longitude === 0) {
                        feedback.textContent = 'Titik tidak valid. Coba ambil lokasi lagi.';
                        return;
                    }
                    latitude.value = coords.latitude.toFixed(7);
                    longitude.value = coords.longitude.toFixed(7);
                    latitude.disabled = longitude.disabled = false;
                    const point = latitude.value + ', ' + longitude.value;
                    feedback.textContent = point + ' (akurasi ±' + Math.ceil(coords.accuracy) + ' m)';
                    preview.href = 'https://www.google.com/maps?q=' + encodeURIComponent(point);
                    preview.hidden = false;
                    share.querySelector('span').textContent = 'Ambil ulang lokasi';
                    submit.disabled = false;
                }, error => {
                    if (current !== attempt) return;
                    share.disabled = false;
                    feedback.textContent = error.code === 1
                        ? 'Izinkan akses lokasi di pengaturan browser dan perangkat, lalu coba lagi.'
                        : 'Lokasi belum tersedia. Aktifkan GPS dan coba lagi di tempat terbuka.';
                }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
            });
        })();
    </script>
@endpush
