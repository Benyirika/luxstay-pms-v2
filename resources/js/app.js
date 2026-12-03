import Alpine from 'alpinejs';
import autoAnimate from '@formkit/auto-animate';
import ApexCharts from 'apexcharts';
import flatpickr from 'flatpickr';
import { Spanish } from 'flatpickr/dist/l10n/es.js';
import Swal from 'sweetalert2';
import { createIcons, icons } from 'lucide';
import SignaturePad from 'signature_pad';
import * as FilePond from 'filepond';
import FilePondPluginImagePreview from 'filepond-plugin-image-preview';
import FilePondPluginFileValidateType from 'filepond-plugin-file-validate-type';
import Cleave from 'cleave.js';

import 'flatpickr/dist/flatpickr.min.css';
import 'filepond/dist/filepond.min.css';
import 'filepond-plugin-image-preview/dist/filepond-plugin-image-preview.css';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

FilePond.registerPlugin(FilePondPluginImagePreview, FilePondPluginFileValidateType);

window.Alpine = Alpine;
window.ApexCharts = ApexCharts;
window.Swal = Swal;
window.SignaturePad = SignaturePad;
window.FilePond = FilePond;
window.Cleave = Cleave;
window.Pusher = Pusher;

if (import.meta.env.VITE_REVERB_APP_KEY) {
    try {
        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
            wsPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
            wssPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
            forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
            enabledTransports: ['ws', 'wss'],
        });
    } catch (e) {
        console.warn('Reverb no disponible en producción; sincronización activa por polling.');
    }
}

Alpine.directive('auto-animate', (el) => {
    autoAnimate(el);
});

flatpickr.localize(Spanish);
window.flatpickr = flatpickr;

document.addEventListener('DOMContentLoaded', () => {
    createIcons({ icons });
});

Alpine.start();