function youtubeRationaleEmbedUrl(value) {
    try {
        const url = new URL(value);
        if (url.protocol !== 'https:' || url.username || url.password || url.port) return '';
        const host = url.hostname.toLowerCase();
        let id = '';
        if (['youtu.be', 'www.youtu.be'].includes(host)) id = url.pathname.replace(/^\/+|\/+$/g, '');
        else if (['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'].includes(host)) {
            if (url.pathname === '/watch') id = url.searchParams.get('v') || '';
            else id = url.pathname.match(/^\/(?:embed|shorts|live)\/([^/]+)\/?$/)?.[1] || '';
        }
        return /^[a-zA-Z0-9_-]{11}$/.test(id) ? `https://www.youtube-nocookie.com/embed/${id}` : '';
    } catch (_) { return ''; }
}

function rationaleVideoHtml(value) {
    const embed = youtubeRationaleEmbedUrl(value);
    if (!embed) return '';
    const id = embed.split('/').pop();
    return `<div class="rationale-video-player" style="margin-top:1rem"><iframe src="${embed}" title="Question rationale video" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen style="display:block;width:100%;aspect-ratio:16/9;border:0;border-radius:10px"></iframe><a href="https://www.youtube.com/watch?v=${id}" target="_blank" rel="noopener noreferrer">Open video on YouTube</a></div>`;
}
