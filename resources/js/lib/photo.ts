// The square part of a picture that becomes the photo. The centre is a share of the turned picture.
export type Cut = { x: number; y: number; zoom: number; turns: number; flipX: 1 | -1; flipY: 1 | -1 };
export type Photo = { file: File; image: ImageBitmap; cut: Cut };

export const WHOLE: Cut = { x: 0.5, y: 0.5, zoom: 1, turns: 0, flipX: 1, flipY: 1 };

const LARGEST = 500;
const DEEPEST_ZOOM = 8;
const KEPT_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const between = (value: number, from: number, to: number) => Math.min(Math.max(value, from), to);

const turned = ({ width, height }: ImageBitmap, { turns }: Cut) => (turns % 2 === 0 ? { width, height } : { width: height, height: width });

const sideOf = (image: ImageBitmap, { zoom }: Cut) => Math.min(image.width, image.height) / zoom;

// Keeps the square inside the picture.
export function within(image: ImageBitmap, cut: Cut): Cut {
    const { width, height } = turned(image, cut);
    const zoom = between(cut.zoom, 1, DEEPEST_ZOOM);
    const half = sideOf(image, { ...cut, zoom }) / 2;

    return { ...cut, zoom, x: between(cut.x, half / width, 1 - half / width), y: between(cut.y, half / height, 1 - half / height) };
}

// Moves the picture under the square by a share of the square.
export function moved(image: ImageBitmap, cut: Cut, right: number, down: number) {
    const { width, height } = turned(image, cut);
    const side = sideOf(image, cut);

    return within(image, { ...cut, x: cut.x - (right * side) / width, y: cut.y - (down * side) / height });
}

export function draw(canvas: HTMLCanvasElement, image: ImageBitmap, cut: Cut, size: number) {
    const { width, height } = turned(image, cut);
    const context = canvas.getContext('2d');

    canvas.width = size;
    canvas.height = size;

    if (context) {
        context.imageSmoothingQuality = 'high';
        context.scale(size / sideOf(image, cut), size / sideOf(image, cut));
        context.translate(sideOf(image, cut) / 2 + width * (0.5 - cut.x), sideOf(image, cut) / 2 + height * (0.5 - cut.y));
        context.scale(cut.flipX, cut.flipY);
        context.rotate((cut.turns * Math.PI) / 2);
        context.drawImage(image, -image.width / 2, -image.height / 2);
    }
}

export async function cutOut(image: ImageBitmap, cut: Cut, { name, type }: { name: string; type: string }): Promise<Photo> {
    const canvas = document.createElement('canvas');
    const kept = KEPT_TYPES.includes(type) ? type : 'image/png';

    draw(canvas, image, cut, Math.round(Math.min(LARGEST, sideOf(image, cut))));

    const blob = await new Promise<Blob | null>((done) => canvas.toBlob(done, kept));

    if (!blob) {
        throw new Error('The browser could not draw the photo.');
    }

    return { file: new File([blob], name, { type: blob.type }), image, cut };
}
