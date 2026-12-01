import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = {
        stops: Array,
        geometry: Object,
    };

    connect() {
        if (typeof L === 'undefined') {
            return;
        }

        this.map = L.map(this.element);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 18,
        }).addTo(this.map);

        const latLngs = [];

        if (this.hasGeometryValue && Array.isArray(this.geometryValue.coordinates) && this.geometryValue.coordinates.length >= 2) {
            const routeLatLngs = this.geometryValue.coordinates.map(([lon, lat]) => [lat, lon]);
            L.polyline(routeLatLngs, { color: '#198754', weight: 5, opacity: 0.85 }).addTo(this.map);
            latLngs.push(...routeLatLngs);
        }

        if (this.hasStopsValue) {
            this.stopsValue.forEach((stop, index) => {
                if (typeof stop.lat !== 'number' || typeof stop.lon !== 'number') {
                    return;
                }
                const point = [stop.lat, stop.lon];
                latLngs.push(point);
                L.circleMarker(point, {
                    radius: index === 0 || index === this.stopsValue.length - 1 ? 8 : 6,
                    color: '#0f5132',
                    fillColor: index === 0 ? '#198754' : (index === this.stopsValue.length - 1 ? '#0d6efd' : '#ffc107'),
                    fillOpacity: 1,
                    weight: 2,
                })
                    .bindPopup(`<strong>${stop.name}</strong><br>${stop.meetingPoint || ''}<br><small>${stop.time || ''}</small>`)
                    .addTo(this.map);
            });
        }

        if (latLngs.length >= 2) {
            this.map.fitBounds(latLngs, { padding: [30, 30] });
        } else {
            this.map.setView([31.6295, -7.9811], 6);
        }
    }

    disconnect() {
        if (this.map) {
            this.map.remove();
        }
    }
}
