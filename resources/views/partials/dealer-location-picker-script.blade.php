<script>
function initializeDealerLocalityPicker(prefix) {
    const county = document.getElementById(prefix + "County");
    if (!county) return null;

    const locality = document.getElementById(prefix + "Locality");
    const status = document.getElementById(prefix + "LocalityStatus");
    const retry = document.getElementById(prefix + "LocalityRetry");
    const value = () => ({ county_id: county.value || null, locality_id: locality.value || null });
    let saved = value();
    let pending;

    async function loadLocalities() {
        pending?.abort();
        retry.hidden = true;
        status.textContent = "";
        locality.replaceChildren(new Option("Alege mai întâi județul", ""));
        locality.disabled = true;
        if (!county.value) return;

        const request = new AbortController();
        pending = request;
        status.textContent = "Se încarcă localitățile…";
        try {
            const url = county.dataset.localitiesUrl.replace("__county__", encodeURIComponent(county.value));
            const response = await fetch(url, { headers: { "Accept": "application/json" }, signal: request.signal });
            if (!response.ok) throw new Error();
            const choices = await response.json();
            if (request.signal.aborted) return;

            locality.replaceChildren(new Option("Alege localitatea", ""));
            for (const choice of choices) {
                const option = new Option(choice.name, choice.id);
                option.dataset.slug = choice.slug;
                locality.add(option);
            }
            locality.disabled = choices.length === 0;
            status.textContent = choices.length ? "" : "Județul selectat nu are localități disponibile.";
        } catch {
            if (request.signal.aborted) return;
            status.textContent = "Localitățile nu au putut fi încărcate.";
            retry.hidden = false;
        }
    }

    county.addEventListener("change", loadLocalities);
    retry.addEventListener("click", loadLocalities);

    return {
        value,
        changed() {
            const current = value();
            return current.county_id !== saved.county_id || current.locality_id !== saved.locality_id;
        },
        markSaved(location) {
            saved = location;
        },
        reset() {
            county.value = "";
            loadLocalities();
            saved = value();
        },
    };
}
</script>
