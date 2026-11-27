/**
 * YouTube videos in posts are placeholders until the reader selects play;
 * only then does the privacy-enhanced (no-cookie) player load.
 */
export function initializeVideos(): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.addEventListener('click', (event) => {
        const button = (
            event.target as HTMLElement | null
        )?.closest<HTMLElement>('.fa-video-play');
        const box = button?.closest<HTMLElement>('[data-fa-youtube]');
        const id = box?.dataset.faYoutube ?? '';

        if (!box || !/^[-\w]{11}$/.test(id)) {
            return;
        }

        const iframe = document.createElement('iframe');
        iframe.src = `https://www.youtube-nocookie.com/embed/${id}?autoplay=1`;
        iframe.title = 'YouTube video';
        iframe.allow =
            'autoplay; encrypted-media; picture-in-picture; fullscreen';
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        iframe.allowFullscreen = true;
        box.replaceChildren(iframe);
        iframe.focus();
    });
}
