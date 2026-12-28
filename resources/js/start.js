import Alpine from 'alpinejs';

export function start(components = {}) {
    window.Alpine = Alpine;
    for (const [name, component] of Object.entries(components)) {
        Alpine.data(name, component);
    }
    Alpine.start();
}
