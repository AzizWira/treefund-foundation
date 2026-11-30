import { initRupiahInputs } from './rupiah-input';
import { initPaymentWatch } from './payment-watch';
import { initRevisionUI } from './revision-ui';
import { initFilterNavigation } from './filter-navigation';
import { initPaymentMethods, paymentOptions } from './payment-methods';
import { copySimulatorCode, showBankSimulator, showQrisSimulator } from './payment-simulator';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

L.Icon.Default.mergeOptions({ iconUrl: markerIcon, iconRetinaUrl: markerIcon2x, shadowUrl: markerShadow });
const maps = new Map();
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;
const money = value => 'Rp ' + new Intl.NumberFormat('id-ID').format(value);
const text = (tag, value) => { const element = document.createElement(tag); element.textContent = value; return element; };
let evidenceObserver;
let paymentWatch;

function baseMap(element, latitude = -8.12849, longitude = 114.28391, zoom = 12) {
    if (maps.has(element)) return maps.get(element);
    const map = L.map(element, { scrollWheelZoom: false, zoomAnimation: false }).setView([latitude, longitude], zoom);
    maps.set(element, map);
    element._treefundMap = map;
    const tiles = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}', {
        attribution: 'Tiles &copy; Esri &mdash; Sources: Esri, HERE, Garmin, Intermap, USGS, FAO, NPS, NRCAN, GeoBase, IGN, Kadaster NL, Ordnance Survey, Esri Japan, METI, Esri China (Hong Kong), OpenStreetMap contributors, and the GIS User Community',
        maxZoom: 19,
    }).addTo(map);
    let note;
    tiles.on('tileerror', () => {
        if (note) return;
        note = document.createElement('div'); note.className = 'map-network-note'; note.setAttribute('role', 'status');
        note.append(text('span', 'Peta dasar belum dapat dimuat. Data lokasi tetap tersedia.'));
        const retry = text('button', 'Coba ulang'); retry.type = 'button'; retry.className = 'text-link';
        retry.addEventListener('click', () => { note.remove(); note = null; tiles.redraw(); });
        note.append(retry); element.append(note); L.DomEvent.disableClickPropagation(note);
    });
    return map;
}

function fitMap(map, markers, maxZoom = 15) {
    if (markers.length) map.fitBounds(L.featureGroup(markers).getBounds().pad(.2), { maxZoom });
}

function treeMarker(map, row, state) {
    const label = state === 'waiting' ? 'Titik referensi lahan: ' + row.plot : 'Tanam terverifikasi: ' + row.code;
    const icon = new L.Icon.Default({ className: 'tree-marker-' + state });
    return L.marker([row.latitude, row.longitude], { icon, title: label, alt: label }).addTo(map);
}

function separateTreeMarkers(map, markers) {
    const entries = markers.map(marker => ({
        marker,
        location: marker.getLatLng(),
        connector: L.polyline([], { color: '#52675b', weight: 1.5, opacity: .75, interactive: false }).addTo(map),
    }));
    const bounds = L.latLngBounds(entries.map(entry => entry.location));
    function arrange() {
        const placed = [];
        for (const { marker, location, connector } of entries) {
            const origin = map.latLngToLayerPoint(location);
            let point = origin;
            const isOccupied = ({x, y}) => placed.some(other => Math.abs(other.x - x) < 32 && Math.abs(other.y - y) < 43);
            for (let ring = 1; isOccupied(point); ring++) {
                const offsets = [[ring, 0], [-ring, 0], [0, -ring], [0, ring], [ring, -ring], [-ring, -ring], [ring, ring], [-ring, ring]];
                const free = offsets.map(([x, y]) => origin.add([x * 34, y * 44])).find(candidate => !isOccupied(candidate));
                if (free) point = free;
            }
            placed.push(point);
            const displayed = point.equals(origin) ? location : map.layerPointToLatLng(point);
            if (!marker.getLatLng().equals(displayed)) marker.setLatLng(displayed);
            connector.setLatLngs(point.equals(origin) ? [] : [location, displayed]);
        }
    }
    map.on('moveend resize', arrange);
    arrange();

    return {
        fit() {
            if (bounds.isValid()) map.fitBounds(bounds.pad(.2), { maxZoom: 15, padding: [35, 48] });
        },
    };
}

window.TreeFund = {
    miniMap(id) {
        const element = document.getElementById(id);
        if (!element || maps.has(element)) return;
        const map = baseMap(element);
        L.marker([-8.12849, 114.28391]).addTo(map);
    },
};

function initCoordinateMap(element) {
    if (maps.has(element)) return maps.get(element);
    const map = baseMap(element, Number(element.dataset.lat), Number(element.dataset.lng));
    const planting = [Number(element.dataset.lat), Number(element.dataset.lng)];
    const marker = L.marker(planting).addTo(map);
    if (element.hasAttribute('data-plot-lat') && element.hasAttribute('data-plot-lng')) {
        const plot = [Number(element.dataset.plotLat), Number(element.dataset.plotLng)];
        marker.bindPopup('Titik bukti tanam');
        const plotMarker = L.circleMarker(plot, { color: '#b45309', radius: 8 }).addTo(map).bindPopup('Titik referensi lahan');
        fitMap(map, [marker, plotMarker], 16);
        const distance = map.distance(planting, plot);
        const summary = element.nextElementSibling;
        if (summary?.matches('[data-planting-distance]')) {
            const meters = Math.round(distance).toLocaleString('id-ID');
            summary.textContent = distance > 1000
                ? 'Jarak sekitar ' + meters + ' m dari titik referensi lahan. Periksa lokasi sebelum menyetujui.'
                : 'Jarak sekitar ' + meters + ' m dari titik referensi lahan.';
            summary.classList.toggle('flash', distance > 1000);
            summary.classList.toggle('warning', distance > 1000);
        }
    }
    return map;
}

async function initMaps(scope) {
    scope.querySelectorAll('[data-coordinate-map]').forEach(element => {
        if (element.closest('dialog') && !element.closest('dialog').open) return;
        initCoordinateMap(element);
    });
    if (scope.querySelector('#plot-preview-map')) window.TreeFund.miniMap('plot-preview-map');
    const overview = scope.querySelector('[data-overview-map]');
    if (overview) {
        const map = baseMap(overview, -7.5, 112, 7);
        const rows = JSON.parse(scope.querySelector('#overview-map-data').textContent);
        const markers = rows.map(row => {
            const popup = document.createElement('div'); popup.append(text('strong', row.code), text('p', row.plot));
            return L.marker([row.latitude, row.longitude]).addTo(map).bindPopup(popup);
        });
        fitMap(map, markers);
    }
    const treeElement = scope.querySelector('#tree-map');
    if (treeElement) {
        const map = baseMap(treeElement, -7.5, 112, 7);
        try {
            const response = await fetch(treeElement.dataset.mapUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const rows = await response.json();
            if (!treeElement.isConnected) return;
            const selected = Number(new URLSearchParams(location.search).get('tree'));
            const waitingByPlot = new Map();
            const markers = [];
            let selectedMarker;
            for (const row of rows) {
                if (!row.planted) {
                    if (!waitingByPlot.has(row.plot_id)) waitingByPlot.set(row.plot_id, []);
                    waitingByPlot.get(row.plot_id).push(row);
                    continue;
                }
                const popup = document.createElement('div');
                popup.append(text('strong', row.species), text('p', row.code), text('p', row.plot), text('small', 'Diperbarui ' + row.updated_at));
                const marker = treeMarker(map, row, 'verified').bindPopup(popup, { autoPan: false });
                marker.on('click', () => { if (selected !== row.id) location.assign('/trees?tree=' + encodeURIComponent(row.id)); });
                if (selected === row.id) selectedMarker = marker;
                markers.push(marker);
            }
            for (const group of waitingByPlot.values()) {
                const plot = group[0];
                const popup = document.createElement('div');
                popup.className = 'tree-waiting-popup';
                popup.append(text('strong', plot.plot), text('p', 'Titik referensi lahan · ' + group.length + ' pohon menunggu'));
                for (const row of group) {
                    const link = text('a', row.species + ' · ' + row.code);
                    link.href = '/trees?tree=' + encodeURIComponent(row.id);
                    popup.append(link);
                }
                const marker = treeMarker(map, plot, 'waiting').bindPopup(popup, { autoPan: false });
                if (group.some(row => row.id === selected)) selectedMarker = marker;
                markers.push(marker);
            }
            const selectedLocation = selectedMarker?.getLatLng();
            const positions = separateTreeMarkers(map, markers);
            if (selectedLocation) {
                map.setView(selectedLocation, 15);
                selectedMarker.openPopup();
            } else {
                positions.fit();
            }
            scope.querySelector('[data-map-fit]')?.addEventListener('click', positions.fit);
        } catch {
            if (treeElement.isConnected) { const note = text('p', 'Peta belum dapat memuat titik. Foto dan timeline tetap dapat dibaca.'); note.className = 'map-network-note'; note.setAttribute('role', 'status'); treeElement.append(note); }
        }
    }
    const publicElement = scope.querySelector('#public-map');
    if (publicElement) {
        const status = scope.querySelector('[data-public-map-status]');
        const map = baseMap(publicElement, -5, 117, 5);
        try {
            const response = await fetch(publicElement.dataset.mapUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const rows = await response.json();
            if (!publicElement.isConnected) return;
            const markers = rows.map(row => {
                const popup = document.createElement('div');
                popup.className = 'public-plot-popup';
                if (row.photo && (/^assets\/photos\/[a-z0-9-]+\.jpg$/i).test(row.photo)) {
                    const image = document.createElement('img');
                    image.src = '/' + row.photo;
                    image.alt = 'Foto referensi agroforestri';
                    image.width = 210;
                    image.height = 96;
                    image.addEventListener('error', () => image.remove(), { once: true });
                    popup.append(image);
                }
                popup.append(text('strong', row.name), text('p', row.location), text('p', row.group), text('small', row.species.join(', ') + ' · Tersedia ' + row.available + ' pohon'));
                const link = text('a', 'Lihat penawaran →');
                link.href = '/catalog?q=' + encodeURIComponent(row.name);
                popup.append(link);
                return L.marker([row.latitude, row.longitude]).addTo(map).bindPopup(popup);
            });
            fitMap(map, markers, 12);
            scope.querySelector('[data-public-map-fit]')?.addEventListener('click', () => fitMap(map, markers, 12));
            status.textContent = rows.length + ' lahan terverifikasi tersedia pada katalog. Klik penanda untuk melihat penawaran.';
        } catch {
            if (status?.isConnected) status.textContent = 'Data peta belum dapat dimuat. Penawaran tetap tersedia pada katalog.';
        }
    }
}

function loadEvidence(image) {
    const source = image.dataset.evidenceSrc;
    if (!source) return;
    image.src = source;
    image.removeAttribute('data-evidence-src');
}

function openReview(button) {
    const dialog = document.getElementById(button.dataset.reviewTarget);
    if (!dialog || dialog.open) return;
    dialog.showModal();
    dialog.querySelectorAll('[data-evidence-src]').forEach(loadEvidence);
    requestAnimationFrame(() => dialog.querySelectorAll('[data-coordinate-map]').forEach(element => {
        initCoordinateMap(element).invalidateSize();
    }));
}

function initTreePicker(scope) {
    const picker = scope.querySelector('[data-tree-picker]');
    if (!picker) return;

    picker.querySelector('[data-tree-search]').addEventListener('input', event => {
        const words = event.target.value.toLocaleLowerCase('id-ID').trim().split(/\s+/).filter(Boolean);
        let matches = 0;
        for (const group of picker.querySelectorAll('[data-tree-group]')) {
            let count = 0;
            for (const option of group.querySelectorAll('[data-tree-option]')) {
                const label = option.textContent.toLocaleLowerCase('id-ID');
                option.hidden = !words.every(word => label.includes(word));
                if (!option.hidden) count++;
            }
            group.hidden = words.length > 0 && count === 0;
            group.querySelector('[data-tree-count]').textContent = count;
            matches += count;
        }
        picker.querySelector('[data-tree-search-empty]').hidden = !words.length || matches > 0;
    });
}

function initializePage(scope = document) {
    initRupiahInputs(scope);
    initRevisionUI(scope);
    initTreePicker(scope);
    initPaymentMethods(scope);
    scope.querySelectorAll('[data-checkout]').forEach(form => {
        const quantity = form.querySelector('[data-quantity]');
        const update = () => scope.querySelector('[data-total]').textContent = money(Number(quantity.value) * Number(form.dataset.price));
        quantity.addEventListener('input', update); update();
    });
    evidenceObserver?.disconnect();
    if ('IntersectionObserver' in window) {
        evidenceObserver = new IntersectionObserver(entries => entries.forEach(entry => {
            if (entry.isIntersecting) { loadEvidence(entry.target); evidenceObserver.unobserve(entry.target); }
        }), { rootMargin: '100px 0px' });
        scope.querySelectorAll('[data-evidence-src]').forEach(image => evidenceObserver.observe(image));
    } else scope.querySelectorAll('[data-evidence-src]').forEach(loadEvidence);
    initMaps(scope);
    const focused = new URLSearchParams(location.search).get('review');
    const target = /^[1-9][0-9]*$/.test(focused || '') ? 'review-' + focused : (location.hash.startsWith('#review-') ? location.hash.slice(1) : null);
    if (target) { const button = scope.querySelector(`[data-review-target="${CSS.escape(target)}"]`); if (button) openReview(button); }
    if (location.hash.startsWith('#edit-')) openDetails(location.hash.slice(1));
}

function openDetails(id) {
    const section = document.getElementById(id);
    const details = section?.querySelector('details');
    if (!details) return;
    details.open = true;
    section.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
}

const sidebar = document.getElementById('sidebar');
const scrim = document.querySelector('[data-sidebar-close]');
function setSidebar(open) {
    sidebar?.classList.toggle('open', open);
    if (scrim) scrim.hidden = !open;
    document.querySelector('[data-sidebar]')?.setAttribute('aria-expanded', String(open));
}

document.addEventListener('click', event => {
    const button = event.target.closest('[data-sidebar],[data-sidebar-close],[data-review-target],[data-open-details],[data-gps],[data-public-menu]');
    if (button?.hasAttribute('data-sidebar')) setSidebar(!sidebar?.classList.contains('open'));
    else if (button?.hasAttribute('data-sidebar-close')) setSidebar(false);
    else if (button?.hasAttribute('data-review-target')) openReview(button);
    else if (button?.hasAttribute('data-open-details')) { event.preventDefault(); openDetails(button.dataset.openDetails); }
    else if (button?.hasAttribute('data-gps')) recordGPS(button);
    else if (button?.hasAttribute('data-public-menu')) {
        const open = document.getElementById('website-nav')?.classList.toggle('open');
        button.setAttribute('aria-expanded', String(!!open));
    }
    if (innerWidth <= 700 && sidebar?.classList.contains('open') && !sidebar.contains(event.target) && !event.target.closest('[data-sidebar]')) setSidebar(false);
    const decision = event.target.closest('button[name="decision"]');
    if (decision) { const note = decision.form?.querySelector('[name="review_note"],[name="note"]'); if (note) note.required = decision.value === 'revision'; }
    const demo = event.target.closest('[data-demo-account]');
    if (demo) {
        const form = document.querySelector('form[action="/login"]');
        if (form) {
            form.elements.namedItem('email').value = demo.dataset.demoAccount;
            form.elements.namedItem('password').value = demo.dataset.demoPassword;
            form.querySelector('button[type="submit"]').focus();
        }
    }
    const pay = event.target.closest('[data-pay]');
    if (pay) payOrder(pay);
    const copy = event.target.closest('[data-copy-simulator], [data-copy-bank-code]');
    if (copy) copySimulatorCode(copy);
    const back = event.target.closest('[data-back]');
    if (back) { if (history.length > 1) history.back(); else location.assign('/dashboard'); }
});
document.addEventListener('keydown', event => { if (event.key === 'Escape') setSidebar(false); });

function recordGPS(button) {
    const form = button.closest('form');
    const status = form?.querySelector('[data-gps-status]');
    if (!form || !navigator.geolocation) { if (status) status.textContent = 'GPS tidak tersedia. Masukkan koordinat secara manual.'; return; }
    button.disabled = true;
    if (status) status.textContent = 'Membaca lokasi perangkat…';
    navigator.geolocation.getCurrentPosition(position => {
        form.querySelector('[name=latitude]').value = position.coords.latitude.toFixed(7);
        form.querySelector('[name=longitude]').value = position.coords.longitude.toFixed(7);
        if (status) status.textContent = 'Koordinat terbaca. Akurasi perangkat sekitar ' + Math.round(position.coords.accuracy) + ' meter; tetap diperiksa Admin.';
        button.disabled = false;
    }, () => { button.disabled = false; if (status) status.textContent = 'Lokasi belum dapat diakses. Periksa izin browser atau masukkan koordinat secara manual.'; }, { enableHighAccuracy: true, timeout: 15000 });
}

document.addEventListener('change', event => {
    const input = event.target;
    if (!input.matches('input[type=file]')) return;
    input.setCustomValidity('');
    input.parentElement.querySelector('.photo-preview')?.remove();
    const file = input.files?.[0];
    if (!file) return;
    const max = Number(input.dataset.maxMb || (input.name === 'document' ? 10 : 5));
    if (file.size > max * 1024 * 1024) { input.setCustomValidity('Ukuran berkas maksimal ' + max + ' MB.'); input.reportValidity(); return; }
    if (!file.type.startsWith('image/')) return;
    const image = document.createElement('img'); image.className = 'photo-preview'; image.alt = 'Pratinjau berkas yang dipilih';
    const url = URL.createObjectURL(file); image.onload = () => URL.revokeObjectURL(url); image.src = url; input.parentElement.append(image);
});

let busyIndicator;
let activeOperation;

function beginOperation(message) {
    if (activeOperation) return null;
    const operation = {};
    activeOperation = operation;
    busyIndicator ??= document.createElement('div');
    busyIndicator.className = 'operation-indicator';
    busyIndicator.setAttribute('role', 'status');
    const textBox = text('span', message);
    const spinner = document.createElement('i');
    spinner.setAttribute('aria-hidden', 'true');
    busyIndicator.replaceChildren(spinner, textBox);
    document.body.append(busyIndicator);
    return () => {
        if (activeOperation !== operation) return;
        activeOperation = null;
        busyIndicator.remove();
    };
}

document.addEventListener('click', event => {
    if (activeOperation && event.target.closest('a,button,input,select,textarea,summary')) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
document.addEventListener('submit', event => {
    if (activeOperation) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || form.method.toLowerCase() !== 'post' || form.target) return;
    beginOperation('Menyimpan perubahan…');
});
document.addEventListener('treefund:form-processing', () => beginOperation('Menyimpan perubahan…'));
window.addEventListener('pageshow', () => {
    activeOperation = null;
    busyIndicator?.remove();
});

async function payOrder(button) {
    if (button.disabled || activeOperation) return;
    const message = document.querySelector('[data-payment-message]');
    const { method, bank } = button.dataset;
    const finishPreparing = beginOperation('Menyiapkan pembayaran Sandbox…');
    let confirming = false;
    let popupSettled = false;
    button.disabled = true;
    const releaseButton = () => { button.disabled = false; };
    const confirmStatus = async (hint, waitForSettlement = false) => {
        if (confirming) return;
        confirming = true;
        message.textContent = hint;
        const finish = beginOperation(hint);
        const timeout = new Promise(resolve => setTimeout(resolve, waitForSettlement ? 12000 : 6000));
        let reloading = false;
        try {
            const check = paymentWatch?.check();
            const status = await Promise.race([check, timeout]);
            if (status && status !== 'pending') {
                reloading = true;
                return;
            }
            if (waitForSettlement && status === 'pending') await timeout;
            message.textContent = 'Status belum dikonfirmasi. TreeFund akan memeriksa otomatis.';
        } finally {
            if (!reloading) {
                finish?.();
                releaseButton();
                confirming = false;
            }
        }
    };
    try {
        const response = await fetch(button.dataset.pay, {
            method: 'POST', credentials: 'same-origin', signal: AbortSignal.timeout(25000),
            headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ method }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat()[0] ?? data.message ?? 'Pembayaran belum dapat dibuka.');
        if (data.qr_url) {
            showQrisSimulator(data.qr_url);
            paymentWatch?.start();
            releaseButton();
            return;
        }
        if (!window.snap) throw new Error('Snap Midtrans belum dimuat. Periksa koneksi internet dan client key.');
        finishPreparing();
        paymentWatch?.start();
        window.snap.pay(data.token, {
            ...paymentOptions(method, bank),
            onSuccess: () => {
                popupSettled = true;
                confirmStatus('Pembayaran diterima. Mengonfirmasi ke server…', true);
            },
            onPending: result => {
                popupSettled = true;
                showBankSimulator(result);
                message.textContent = 'Menunggu pembayaran. Status diperiksa otomatis.';
                paymentWatch?.start();
                releaseButton();
            },
            onError: () => {
                popupSettled = true;
                confirmStatus('Memeriksa hasil pembayaran…');
            },
            onClose: () => {
                if (!popupSettled) confirmStatus('Popup ditutup. Memeriksa status pembayaran…');
            },
        });
    } catch (error) {
        message.textContent = error.name === 'TimeoutError' ? 'Pembayaran belum dapat dibuka. Silakan coba lagi.' : error.message;
        releaseButton();
    } finally {
        finishPreparing();
    }
}

initializePage();
paymentWatch = initPaymentWatch({ csrf, onPaymentDetails: showBankSimulator });
initFilterNavigation({
    beforeReplace(main) {
        evidenceObserver?.disconnect();
        for (const [element, map] of maps) if (main.contains(element)) { map.remove(); maps.delete(element); }
    },
    afterReplace: initializePage,
});
window.addEventListener('pagehide', () => evidenceObserver?.disconnect());
window.addEventListener('pageshow', event => {
    if (event.persisted) document.querySelectorAll('[data-evidence-src]').forEach(image => evidenceObserver?.observe(image));
});
