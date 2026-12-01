import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['stopsContainer', 'mapContainer', 'summaryBox', 'stopTemplate', 'estimateBtn', 'totalPriceInput'];
    static values = {
        estimateUrl: String,
    };

    connect() {
        this.stopIndex = this.stopsContainerTarget.querySelectorAll('.stop-row').length;
        this.routeLayer = null;
        this.markersLayer = null;

        if (typeof L !== 'undefined' && this.hasMapContainerTarget) {
            this.map = L.map(this.mapContainerTarget).setView([31.7917, -7.0926], 6);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 18,
            }).addTo(this.map);
            this.markersLayer = L.layerGroup().addTo(this.map);
        }

        this.refreshOrderLabels();
    }

    addStop(event) {
        event.preventDefault();
        const html = this.stopTemplateTarget.innerHTML.replace(/__INDEX__/g, String(this.stopIndex));
        this.stopIndex += 1;

        const rows = this.stopsContainerTarget.querySelectorAll('.stop-row');
        const lastRow = rows[rows.length - 1];
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        const newRow = wrapper.firstElementChild;

        if (lastRow) {
            this.stopsContainerTarget.insertBefore(newRow, lastRow);
        } else {
            this.stopsContainerTarget.appendChild(newRow);
        }

        this.refreshOrderLabels();
    }

    removeStop(event) {
        event.preventDefault();
        const rows = this.stopsContainerTarget.querySelectorAll('.stop-row');
        if (rows.length <= 2) {
            return;
        }
        const row = event.target.closest('.stop-row');
        if (row) {
            row.remove();
            this.refreshOrderLabels();
        }
    }

    refreshOrderLabels() {
        const rows = this.stopsContainerTarget.querySelectorAll('.stop-row');
        rows.forEach((row, index) => {
            const badge = row.querySelector('.stop-role-badge');
            const removeBtn = row.querySelector('.remove-stop-btn');

            if (badge) {
                if (index === 0) {
                    badge.textContent = 'Départ';
                    badge.className = 'badge bg-success stop-role-badge';
                } else if (index === rows.length - 1) {
                    badge.textContent = 'Arrivée';
                    badge.className = 'badge bg-primary stop-role-badge';
                } else {
                    badge.textContent = `Étape ${index}`;
                    badge.className = 'badge bg-warning text-dark stop-role-badge';
                }
            }

            if (removeBtn) {
                removeBtn.classList.toggle('d-none', rows.length <= 2 || index === 0 || index === rows.length - 1);
            }

            row.querySelectorAll('input, select').forEach((input) => {
                const name = input.getAttribute('name');
                if (name) {
                    input.setAttribute('name', name.replace(/stops\[\d+\]/, `stops[${index}]`));
                }
            });
        });

        this.syncCityOptions();
    }

    syncCityOptions(event) {
        const selects = Array.from(this.stopsContainerTarget.querySelectorAll('.stop-city-select'));
        const changedSelect = event?.target;
        const selectedElsewhere = new Set();

        selects.forEach((select) => {
            if (select.value !== '') {
                if (changedSelect && select !== changedSelect && select.value === changedSelect.value) {
                    // Keep the newly selected value on changedSelect and clear any duplicate if needed
                    select.value = '';
                }
            }
        });

        selects.forEach((currentSelect) => {
            const otherValues = new Set(
                selects
                    .filter((s) => s !== currentSelect && s.value !== '')
                    .map((s) => s.value)
            );

            Array.from(currentSelect.options).forEach((opt) => {
                if (!opt.value) {
                    return;
                }
                const taken = otherValues.has(opt.value);
                opt.disabled = taken;
                opt.hidden = taken;
            });
        });
    }

    async estimateRoute(event) {
        if (event) {
            event.preventDefault();
        }

        const rows = Array.from(this.stopsContainerTarget.querySelectorAll('.stop-row'));
        const cityIds = rows
            .map((row) => row.querySelector('.stop-city-select')?.value)
            .filter((val) => val && val !== '');

        if (cityIds.length < 2) {
            this.summaryBoxTarget.innerHTML = '<div class="alert alert-warning mb-0">Sélectionnez au moins une ville de départ et d\'arrivée.</div>';
            return;
        }

        if (this.hasEstimateBtnTarget) {
            this.estimateBtnTarget.disabled = true;
            this.estimateBtnTarget.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Calcul OSRM...';
        }

        try {
            const response = await fetch(this.estimateUrlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ cityIds }),
            });
            const data = await response.json();

            if (!response.ok || data.error) {
                this.summaryBoxTarget.innerHTML = `<div class="alert alert-danger mb-0">${data.error || 'Erreur lors du calcul.'}</div>`;
                return;
            }

            const baseTimeInput = rows[0].querySelector('.stop-time-input');
            const baseDate = baseTimeInput && baseTimeInput.value ? new Date(baseTimeInput.value) : null;

            if (this.hasTotalPriceInputTarget && data.suggestedTotalPriceMad) {
                this.totalPriceInputTarget.value = String(data.suggestedTotalPriceMad);
            }

            rows.forEach((row, idx) => {
                const stopEst = data.stops[idx];
                if (!stopEst) {
                    return;
                }
                if (idx > 0 && baseDate && !Number.isNaN(baseDate.getTime())) {
                    const estTime = new Date(baseDate.getTime() + stopEst.durationFromOriginMinutes * 60000);
                    const timeInput = row.querySelector('.stop-time-input');
                    if (timeInput) {
                        timeInput.value = this.formatLocalDateTime(estTime);
                    }
                }
            });

            const hours = Math.floor(data.totalDurationMinutes / 60);
            const mins = data.totalDurationMinutes % 60;
            const fallbackNote = data.isFallback
                ? '<span class="badge bg-warning text-dark ms-2">Estimation hors-ligne (Haversine)</span>'
                : '<span class="badge bg-success ms-2">Itinéraire routier OSRM</span>';

            this.summaryBoxTarget.innerHTML = `
                <div class="alert alert-success mb-0">
                    <div class="fw-semibold mb-1">Estimation calculée ${fallbackNote}</div>
                    <div class="small">
                        Distance totale : <strong>${data.totalDistanceKm} km</strong> ·
                        Durée estimée : <strong>${hours}h${String(mins).padStart(2, '0')}</strong> ·
                        Tarif conseillé (départ → arrivée) : <strong>${data.suggestedTotalPriceMad} MAD</strong>
                    </div>
                </div>
            `;

            this.renderMap(data);
        } catch (err) {
            this.summaryBoxTarget.innerHTML = '<div class="alert alert-danger mb-0">Impossible de joindre le service d\'itinéraire.</div>';
        } finally {
            if (this.hasEstimateBtnTarget) {
                this.estimateBtnTarget.disabled = false;
                this.estimateBtnTarget.innerHTML = '<i class="bi bi-signpost-split me-1"></i>Calculer l\'itinéraire & prix suggéré (OSRM)';
            }
        }
    }

    renderMap(data) {
        if (!this.map) {
            return;
        }
        if (this.routeLayer) {
            this.map.removeLayer(this.routeLayer);
        }
        this.markersLayer.clearLayers();

        const bounds = [];
        if (data.geometry && Array.isArray(data.geometry.coordinates)) {
            const latLngs = data.geometry.coordinates.map(([lon, lat]) => [lat, lon]);
            this.routeLayer = L.polyline(latLngs, { color: '#198754', weight: 5 }).addTo(this.map);
            bounds.push(...latLngs);
        }

        if (Array.isArray(data.waypoints)) {
            data.waypoints.forEach((wp) => {
                const pt = [wp.latitude, wp.longitude];
                bounds.push(pt);
                L.marker(pt).bindPopup(`<strong>${wp.name}</strong>`).addTo(this.markersLayer);
            });
        }

        if (bounds.length >= 2) {
            this.map.fitBounds(bounds, { padding: [25, 25] });
        }
    }

    formatLocalDateTime(date) {
        const pad = (n) => String(n).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    }

    disconnect() {
        if (this.map) {
            this.map.remove();
        }
    }
}
