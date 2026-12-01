import { usePage } from '@inertiajs/react';

export function areaRoute(name, params, area) {
    return route(`tenant.${area}.${name}`, params);
}

export function useAreaRoute() {
    const area = usePage().props.area;

    return (name, params) => areaRoute(name, params, area);
}
