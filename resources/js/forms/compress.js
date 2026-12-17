// Client-side image compression: canvas → JPEG (max edge 2000px, quality ≈ 0.8), EXIF orientation respected.
// PDFs and anything the browser cannot decode pass through untouched (the server re-encodes and validates anyway).

const decode = async (file) => {
    if ('createImageBitmap' in window) {
        try {
            return await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch {
            /* fall through to <img> decoding */
        }
    }

    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve(image); // modern browsers apply EXIF orientation to <img> by default
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('decode'));
        };
        image.src = url;
    });
};

export async function compressImage(file, { maxEdge = 2000, quality = 0.8 } = {}) {
    if (!file.type.startsWith('image/') && !/\.(heic|heif)$/i.test(file.name)) return file;

    let source;
    try {
        source = await decode(file);
    } catch {
        return file;
    }

    const width = source.width || source.naturalWidth;
    const height = source.height || source.naturalHeight;
    if (!width || !height) return file;

    const scale = Math.min(1, maxEdge / Math.max(width, height));

    // Small JPEG/WebP files that need no resize are sent as they are.
    if (scale === 1 && file.size <= 1.5 * 1048576 && /^image\/(jpeg|webp)$/.test(file.type)) {
        source.close?.();
        return file;
    }

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff'; // transparent PNG areas become white in JPEG
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(source, 0, 0, canvas.width, canvas.height);
    source.close?.();

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    if (!blob || (blob.size >= file.size && /^image\/(jpeg|png|webp)$/.test(file.type))) return file;

    const name = file.name.replace(/\.[^.]+$/, '') || 'poza';
    return new File([blob], `${name}.jpg`, { type: 'image/jpeg', lastModified: file.lastModified });
}
