import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'results'];
    static values = { url: String, endpoint: String };

    clear() {
        clearTimeout(this.timer);
        this.request?.abort();
        this.resultsTarget.replaceChildren();
    }

    disconnect() { this.clear(); }

    dismiss(event) {
        if (!this.element.contains(event.target)) this.clear();
    }

    navigate(event) {
        const links = [...this.resultsTarget.querySelectorAll('a')];
        if (event.key === 'Escape') {
            this.clear();
            this.inputTarget.focus();
        } else if (links.length && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            const next = links.indexOf(event.target) + (event.key === 'ArrowDown' ? 1 : -1);
            (links[next] ?? this.inputTarget).focus();
        } else if (event.key === 'Enter' && event.target === this.inputTarget) {
            event.preventDefault();
            if (links.length) links[0].click();
            else this.search(true);
        }
    }

    search(immediate = false) {
        this.clear();
        const name = this.inputTarget.value.trim();
        if (name.length < 2) {
            if (name || immediate === true) this.resultsTarget.textContent = 'Wpisz co najmniej dwa znaki.';
            return;
        }
        this.timer = setTimeout(() => this.lookup(name), immediate === true ? 0 : 280);
    }

    async lookup(name) {
        this.request = new AbortController();
        const { signal } = this.request;
        const timeout = setTimeout(() => {
            if (!signal.aborted) {
                this.request.abort();
                this.resultsTarget.textContent = 'Wyszukiwanie trwa zbyt długo. Spróbuj ponownie.';
            }
        }, 6000);
        this.resultsTarget.textContent = 'Szukam miejscowości…';
        try {
            const params = new URLSearchParams({ name });
            const response = await fetch(this.endpointValue + '?' + params, { signal });
            if (!response.ok) throw new Error();
            const { results = [] } = await response.json();
            if (signal.aborted) return;
            const links = results.map(place => {
                const link = document.createElement('a');
                const url = new URL(this.urlValue, location.origin);
                url.search = new URLSearchParams({ name: place.name, latitude: place.latitude, longitude: place.longitude });
                link.href = url;
                link.textContent = [...new Set([place.name, place.district, place.region].filter(Boolean))].join(' · ');
                return link;
            });
            this.resultsTarget.replaceChildren(...links);
            if (!links.length) this.resultsTarget.textContent = 'Nie znaleziono miejscowości.';
        } catch {
            if (!signal.aborted) this.resultsTarget.textContent = 'Wyszukiwanie niedostępne. Spróbuj ponownie.';
        } finally {
            clearTimeout(timeout);
        }
    }
}
