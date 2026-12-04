// Match material and labor by description, unit and quantity. Keep repeated
// scopes as separate pairs and retain every unmatched service-only row.
export function groupProjectMaterials(materials = []) {
    const normalize = value => String(value ?? '').trim().replace(/\s+/g, ' ').toLowerCase();
    const key = row => `${normalize(row.name)}|${normalize(row.unit)}|${Number(row.quantity_planned)}`;
    const services = new Map();
    const ordered = [...materials].sort((a, b) => Number(a.id) - Number(b.id));
    for (const row of ordered.filter(row => row.is_service)) {
        const identity = key(row);
        if (!services.has(identity)) services.set(identity, []);
        services.get(identity).push(row);
    }
    const used = new Set();
    const groups = ordered.filter(row => !row.is_service).map(material => {
        const service = services.get(key(material))?.shift() || null;
        if (service) used.add(service.id);
        return { id: material.id, primary: material, material, service };
    });
    for (const service of ordered.filter(row => row.is_service && !used.has(row.id))) {
        groups.push({ id: service.id, primary: service, material: null, service });
    }
    return groups;
}
