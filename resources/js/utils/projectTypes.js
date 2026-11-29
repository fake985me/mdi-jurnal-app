export const projectTypes = ['installation', 'maintenance_service', 'invest'];

export const projectTypeKey = (type) => {
    const normalized = type === 'design_build' ? 'installation' : type;
    return projectTypes.includes(normalized) ? `projectsPage.types.${normalized}` : 'projectsPage.types.unknown';
};

export const projectTypeBadge = (type) => ({
    installation: 'bg-blue-100 text-blue-800',
    design_build: 'bg-blue-100 text-blue-800',
    maintenance_service: 'bg-amber-100 text-amber-800',
    invest: 'bg-green-100 text-green-800',
}[type] || 'bg-gray-100 text-gray-700');
