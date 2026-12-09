export function mediaUrl(path, serverUrl) {
    if (!path) return '';
    if (/^https?:\/\//i.test(path)) return path;

    const base = String(serverUrl || '').replace(/\/+$/, '');
    const relative = String(path).replace(/^\/+/, '');

    if (relative.startsWith('storage/') || relative.startsWith('media/')) return `${base}/${relative}`;
    return `${base}/storage/${relative}`;
}

export function hideBrokenImage(event) {
    event.target.hidden = true;
}
