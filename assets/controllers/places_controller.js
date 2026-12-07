import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['results'];
    static values = { url: String };

    clear() {
        clearTimeout(this.timer);
        this.request?.abort();
        this.resultsTarget.replaceChildren();
    }

    disconnect() { this.clear(); }

    search(event) {
        this.clear();
        const name = event.target.value.trim();
        if (name.length < 2) return;
        this.request = new AbortController();
        const signal = this.request.signal;
        this.timer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({ name, language: 'pl', count: 6 });
                const response = await fetch('https://geocoding-api.open-meteo.com/v1/search?' + params, { signal });
                if (!response.ok) throw new Error();
                const { results = [] } = await response.json();
                if (signal.aborted) return;
                for (const place of results) {
                    const link = document.createElement('a');
                    const url = new URL(this.urlValue, location.origin);
                    url.search = new URLSearchParams({ name: place.name, latitude: place.latitude, longitude: place.longitude });
                    link.href = url;
                    link.textContent = [place.name, place.admin1, place.country].filter(Boolean).join(' · ');
                    this.resultsTarget.append(link);
                }
                if (!results.length) this.resultsTarget.textContent = 'Nie znaleziono miejscowości.';
            } catch {
                if (!signal.aborted) this.resultsTarget.textContent = 'Wyszukiwanie niedostępne. Spróbuj ponownie.';
            }
        }, 280);
    }
}
