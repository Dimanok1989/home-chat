const imageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];

export function isChatImage(attachment) {
    return attachment.is_image ?? imageTypes.includes(attachment.mime_type);
}

export function formatVideoFormat(attachment) {
    const extension = attachment.original_name.match(/\.([a-z0-9]+)$/i)?.[1];
    return (extension ?? attachment.mime_type.slice('video/'.length)).toUpperCase();
}

export function formatFileSize(bytes) {
    const units = ['Б', 'КБ', 'МБ', 'ГБ'];
    let unit = 0;

    while (bytes >= 1024 && unit < units.length - 1) {
        bytes /= 1024;
        unit += 1;
    }

    return new Intl.NumberFormat('ru', { maximumFractionDigits: unit === 0 ? 0 : 1 })
        .format(bytes) + ' ' + units[unit];
}

export function* fileChunks(file, size, offset = 0) {
    for (let start = offset; start < file.size; start += size) {
        yield { offset: start, blob: file.slice(start, start + size) };
    }
}
