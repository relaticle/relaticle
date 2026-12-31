const PALETTE = ['#ff4d6d', '#ffb703', '#3ddc97', '#4cc9f0', '#7b5cff', '#ff7ab6', '#ff8a3d'];
const STAGE_SHARE = 0.25;
// Gravity is in window heights per second squared, so a burst plays the same at any size.
const GRAVITY = 1.26;
const DRAG = 2.6;
const FACING_DRAG = 3.4;
const RAIN_DRAG = 0.7;
const MAX_DT = 0.05;
const MAX_LIFETIME = 6;
const FADE_OUT = 0.5;
const SHADES = 8;
const BACK_SHADE = 0.88;
const EDGE_SHADE = 0.82;
const PUSH_RADIUS = 120;
const PUSH_GAIN = 0.56;
const MAX_CURSOR_SPEED = 3000;

type Styles = { palette: string[][]; stage: string[] | null };
type Piece = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    drag: number;
    rotation: number;
    rotationSpeed: number;
    tumbleX: number;
    tumbleXSpeed: number;
    tumbleY: number;
    tumbleYSpeed: number;
    flutter: number;
    size: number;
    isRound: boolean;
    width: number;
    height: number;
    styles: string[];
};

// Front and back faces in SHADES brightness steps each, so a frame only picks a string.
const stylesFor = (hex: string) => {
    const rgb = [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16));

    return [1, BACK_SHADE].flatMap((face) =>
        Array.from({ length: SHADES }, (_, level) => {
            const shade = face * (EDGE_SHADE + (1 - EDGE_SHADE) * (level / (SHADES - 1)));

            return `rgb(${rgb.map((channel) => Math.round(channel * shade)).join(',')})`;
        }),
    );
};

const piece = (x: number, y: number, vx: number, vy: number, { palette, stage }: Styles, drag = 1): Piece => {
    const kind = Math.random();
    const isRound = kind < 0.15;
    const isStrip = !isRound && kind < 0.4;

    return {
        x,
        y,
        vx,
        vy,
        drag,
        rotation: Math.random() * Math.PI * 2,
        rotationSpeed: (Math.random() - 0.5) * 10,
        tumbleX: Math.random() * Math.PI * 2,
        tumbleXSpeed: 5 + Math.random() * 8,
        tumbleY: Math.random() * Math.PI * 2,
        tumbleYSpeed: 3 + Math.random() * 6,
        flutter: 120 + Math.random() * 270,
        size: 0.85 + Math.random() * 0.4,
        isRound,
        width: isStrip ? 4 + Math.random() : isRound ? 7 + Math.random() : 8 + Math.random() * 2,
        height: isStrip ? 14 + Math.random() * 2 : 11 + Math.random() * 2,
        styles: stage && Math.random() < STAGE_SHARE ? stage : (palette[Math.floor(Math.random() * palette.length)] as string[]),
    };
};

// Each piece aims at its own point on the top edge, at a speed scaled to that distance. One shared aim point would pile
// both cannons into one clump over the middle of a wide board.
const build = (styles: Styles, width: number, height: number) => {
    const isSmall = width < 640;
    const pieces: Piece[] = [];

    for (const side of [1, -1]) {
        const edge = side > 0 ? -60 : width + 60;

        for (let i = 0; i < (isSmall ? 35 : 50); i++) {
            const around = Math.random() * Math.PI * 2;
            const radius = Math.random() * 50;
            const y = height * 0.85 + Math.sin(around) * radius;
            const reach = width * (0.1 + Math.random() * 0.85);
            const angle = Math.atan2(y, reach) + (Math.random() - 0.5) * 0.12;
            const speed = Math.hypot(reach, y) * (3.3 + Math.random() * 1.1);

            pieces.push(piece(edge + Math.cos(around) * radius, y, side * Math.cos(angle) * speed, -Math.sin(angle) * speed, styles));
        }
    }

    for (let i = 0; i < (isSmall ? 40 : 60); i++) {
        pieces.push(piece(Math.random() * width, -20 - Math.random() * height * 0.6, 0, height * 0.15, styles, RAIN_DRAG));
    }

    return pieces;
};

// Time runs at 0.8 for 0.7s once the cannons peak, so the burst hangs before it falls.
const hang = (since: number) => {
    if (since < 0 || since > 0.7) {
        return 1;
    }

    const ramp = since < 0.05 ? since / 0.05 : since > 0.5 ? (0.7 - since) / 0.2 : 1;

    return 1 - 0.2 * ramp * ramp;
};

// Drag grows as a piece turns flat to its fall, so each piece falls at its own speed. Answers whether the piece just peaked.
const step = (p: Piece, dt: number, gravity: number) => {
    const isRising = p.vy < 0;

    p.tumbleX += p.tumbleXSpeed * dt;
    p.tumbleY += p.tumbleYSpeed * dt;
    p.rotation += p.rotationSpeed * dt;

    const facing = Math.abs(Math.cos(p.tumbleX) * Math.cos(p.tumbleY));
    const decay = Math.exp(-(DRAG + FACING_DRAG * facing) * p.size * p.drag * dt);

    p.vx *= decay;
    p.vy = p.vy * decay + gravity * dt;
    p.x += (p.vx + Math.sin(p.tumbleY) * p.flutter * facing) * dt;
    p.y += p.vy * dt;

    return isRising && p.vy >= 0;
};

const draw = (ctx: CanvasRenderingContext2D, p: Piece, dpr: number) => {
    const flip = Math.cos(p.tumbleX);
    const skew = Math.sin(p.tumbleY) * 0.35;
    const scaleY = Math.max(Math.abs(flip), 0.08);
    const cos = Math.cos(p.rotation);
    const sin = Math.sin(p.rotation);
    const level = Math.min(SHADES - 1, Math.floor(Math.abs(flip) * SHADES));

    ctx.fillStyle = p.styles[(flip >= 0 ? 0 : SHADES) + level] ?? '';
    ctx.setTransform(cos * dpr, sin * dpr, (cos * skew - sin * scaleY) * dpr, (sin * skew + cos * scaleY) * dpr, p.x * dpr, p.y * dpr);

    if (p.isRound) {
        ctx.beginPath();
        ctx.arc(0, 0, p.width / 2, 0, Math.PI * 2);
        ctx.fill();
    } else {
        ctx.fillRect(-p.width / 2, -p.height / 2, p.width, p.height);
    }
};

// Pieces near the cursor take its velocity, so a swipe scatters them and a resting pointer barely moves them.
const pusher = (pieces: Piece[]) => {
    let last: { x: number; y: number; time: number } | null = null;

    return ({ clientX: x, clientY: y, timeStamp: time }: PointerEvent) => {
        const dt = last ? (time - last.time) / 1000 : 0;

        if (last && dt > 0) {
            const [dx, dy] = [x - last.x, y - last.y];
            const length = Math.hypot(dx, dy) || 1;
            const speed = Math.min(length / dt, MAX_CURSOR_SPEED);

            for (const p of pieces) {
                const distance = Math.hypot(p.x - x, p.y - y);

                if (distance < PUSH_RADIUS) {
                    const gain = speed * PUSH_GAIN * (1 - distance / PUSH_RADIUS) ** 2;

                    p.vx += (dx / length) * gain + ((p.x - x) / (distance || 1)) * gain * 0.3;
                    p.vy += (dy / length) * gain + ((p.y - y) / (distance || 1)) * gain * 0.3;
                }
            }
        }

        last = { x, y, time };
    };
};

let addVolley: ((more: Piece[]) => void) | null = null;

const play = (pieces: Piece[]) => {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return;
    }

    canvas.dataset.boardConfetti = '';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:2147483000;';
    document.body.append(canvas);

    const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    const push = pusher(pieces);
    let last = performance.now();
    let elapsed = 0;
    let endsAt = MAX_LIFETIME;
    let peakedAt = Infinity;

    addVolley = (more) => {
        pieces.push(...more);
        endsAt = elapsed + MAX_LIFETIME;
        peakedAt = Infinity;
    };

    const resize = () => {
        canvas.width = window.innerWidth * dpr;
        canvas.height = window.innerHeight * dpr;
    };

    const end = () => {
        window.removeEventListener('resize', resize);
        window.removeEventListener('pointermove', push);
        canvas.remove();
        addVolley = null;
    };

    const frame = (now: number) => {
        const { innerWidth: width, innerHeight: height } = window;
        const dt = Math.min((now - last) / 1000, MAX_DT) * hang(elapsed - peakedAt);
        let kept = 0;

        last = now;
        elapsed += dt;

        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, width, height);
        ctx.globalAlpha = Math.max(0, Math.min(1, (endsAt - elapsed) / FADE_OUT));

        for (const p of pieces) {
            if (step(p, dt, GRAVITY * height) && peakedAt === Infinity) {
                peakedAt = elapsed;
            }

            if (p.y <= height + 40 && p.x >= -400 && p.x <= width + 400) {
                pieces[kept++] = p;
                draw(ctx, p, dpr);
            }
        }

        pieces.length = kept;

        if (kept === 0 || elapsed > endsAt) {
            end();
        } else {
            requestAnimationFrame(frame);
        }
    };

    resize();
    window.addEventListener('resize', resize);
    window.addEventListener('pointermove', push, { passive: true });
    requestAnimationFrame(frame);
};

// For a card that moved into a stage that celebrates, in the colors of that stage.
export const celebrate = (color: string | null) => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const pieces = build({ palette: PALETTE.map(stylesFor), stage: color ? stylesFor(color) : null }, window.innerWidth, window.innerHeight);

    if (addVolley) {
        addVolley(pieces);
    } else {
        play(pieces);
    }
};
