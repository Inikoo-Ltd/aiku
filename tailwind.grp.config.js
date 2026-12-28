/*
 * The back office config: tailwind.config.js plus the dark view (INI-791).
 *
 * Every colour utility carries its light and its dark value in one declaration,
 * rgb(var(--_l, <light>) var(--_d, <dark>) / alpha), and two inherited switches pick one:
 * --_d is empty by default (light), and under html.dark --_l is empty instead. The light
 * value is Tailwind's own, so light renders as before. Where dark wants another class, it is
 * written night:bg-gray-50, a variant only this config knows: the other apps scan the same
 * components and would put every dark: class in the stylesheets they serve to customers.
 *
 * A background that is dark or saturated in the light design (bg-gray-800, bg-red-500)
 * keeps its colour and flips the switches back for its subtree, so the white or pale text
 * written for it stays readable. A light background flips them forward again, for a white
 * panel that sits inside such a block.
 *
 * Only the back office builds with this file; the other apps keep tailwind.config.js.
 */

const plugin = require('tailwindcss/plugin');
const palette = require('tailwindcss/colors');
const base = require('./tailwind.config.js');

const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const NEUTRALS = ['slate', 'gray', 'zinc', 'neutral', 'stone'];
const CHROMATICS = ['red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose'];

const CANVAS = '#1b1d21';
const NEUTRAL_SURFACE = { 50: '#202328', 100: '#26292f', 200: '#2f3238', 300: '#3a3e46' };
const NEUTRAL_INK = { 50: '#23262b', 100: '#2c2f35', 200: '#3a3e45', 300: '#4d525b', 400: '#767c87', 500: '#969ca7', 600: '#b3b8c1', 700: '#c9cdd4', 800: '#dfe2e6', 900: '#e9ebee', 950: '#f1f2f4' };
const NEUTRAL_LINE = { ...NEUTRAL_INK, 50: '#1f2226', 100: '#26292e', 200: '#2f3238', 300: '#3b3f47', 400: '#535861' };
const TINT_STRENGTH = { 50: 0.12, 100: 0.19, 200: 0.28, 300: 0.4 };
const SOLID_FROM = 400;
const MAX_CONTRAST = 14;

const toRgb = (hex) => [1, 3, 5].map((start) => parseInt(hex.slice(start, start + 2), 16));
const channels = (rgb) => rgb.map(Math.round).join(' ');
const mix = (from, to, amount) => from.map((channel, index) => channel + (to[index] - channel) * amount);
const luminance = (rgb) => {
    const [red, green, blue] = rgb.map((channel) => {
        const value = channel / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
};
const contrast = (first, second) => {
    const [lighter, darker] = [luminance(first), luminance(second)].sort((a, b) => b - a);
    return (lighter + 0.05) / (darker + 0.05);
};

const WHITE = [255, 255, 255];
const canvas = toRgb(CANVAS);

/* A colour keeps on the dark canvas the contrast it has on white, a little more where it
 * is low, because pale text on dark reads weaker than dark text on white at one ratio. */
const contrastOnCanvas = (rgb) => {
    const onWhite = contrast(rgb, WHITE);
    const boost = 1.3 - 0.3 * Math.min(1, Math.max(0, (onWhite - 3) / 7));
    return Math.min(MAX_CONTRAST, 1 + (onWhite - 1) * boost);
};

const alongRamp = (ramp, position) => {
    const index = Math.min(ramp.length - 2, Math.floor(position));
    return mix(ramp[index], ramp[index + 1], position - index);
};

const sameContrastOnCanvas = (family, shade) => {
    const ramp = SHADES.map((step) => toRgb(palette[family][step]));
    const wanted = contrastOnCanvas(toRgb(palette[family][shade]));
    let [light, dark] = [0, ramp.length - 1];
    for (let step = 0; step < 24; step++) {
        const middle = (light + dark) / 2;
        if (contrast(alongRamp(ramp, middle), canvas) > wanted) {
            light = middle;
        } else {
            dark = middle;
        }
    }
    return alongRamp(ramp, (light + dark) / 2);
};

/* From 400 up a colour is a signal (a star, a tick, a warning): where it already reads better
 * on the dark canvas untouched than turned round, it stays itself. */
const readableOnCanvas = (family, shade) => {
    const original = toRgb(palette[family][shade]);
    const mirrored = sameContrastOnCanvas(family, shade);
    return shade >= SOLID_FROM && contrast(original, canvas) >= contrast(mirrored, canvas) ? original : mirrored;
};

const dual = (light, dark) => `rgb(var(--_l,${channels(light)})var(--_d,${channels(dark)})/<alpha-value>)`;

/* A dark colour at 15% or less is a tint laid over a pale surface (hover:bg-black/5): on the
 * dark page it turns into the same tint in a light grey. Stronger, it is a scrim over a
 * picture or a solid block, and stays as it is. */
const TINT_UP_TO = 0.15;
const tint = (light, dark) => ({ opacityValue = 1 }) => (parseFloat(opacityValue) <= TINT_UP_TO
    ? dual(light, dark).replace('<alpha-value>', opacityValue)
    : `rgb(${channels(light)}/${opacityValue})`);
const looksTheSame = (light, dark) => light.every((channel, index) => Math.abs(channel - dark[index]) <= 3);

const perShade = (families, darkValue) => Object.fromEntries(families.map((family) => [
    family,
    Object.fromEntries(SHADES.map((shade) => {
        const light = toRgb(palette[family][shade]);
        const dark = darkValue(family, shade);
        return [shade, dark && !looksTheSame(light, dark) ? dual(light, dark) : palette[family][shade]];
    })),
]));

const ink = {
    black: dual([0, 0, 0], toRgb(NEUTRAL_INK[900])),
    ...perShade(NEUTRALS, (family, shade) => toRgb(NEUTRAL_INK[shade])),
    ...perShade(CHROMATICS, readableOnCanvas),
};

const line = {
    ...ink,
    white: dual(WHITE, canvas),
    black: dual([0, 0, 0], WHITE),
    ...perShade(NEUTRALS, (family, shade) => toRgb(NEUTRAL_LINE[shade])),
};
const border = { ...line, DEFAULT: line.gray[200] };

const surface = {
    white: dual(WHITE, canvas),
    black: '#000',
    ...perShade(NEUTRALS, (family, shade) => (NEUTRAL_SURFACE[shade] ? toRgb(NEUTRAL_SURFACE[shade]) : null)),
    ...perShade(CHROMATICS, (family, shade) => (TINT_STRENGTH[shade] ? mix(canvas, toRgb(palette[family][500]), TINT_STRENGTH[shade]) : null)),
};

const background = {
    ...surface,
    black: tint([0, 0, 0], toRgb(NEUTRAL_INK[900])),
    ...Object.fromEntries(NEUTRALS.map((family) => [family, {
        ...surface[family],
        ...Object.fromEntries(SHADES.filter((shade) => shade >= SOLID_FROM).map((shade) => [shade, tint(toRgb(palette[family][shade]), toRgb(NEUTRAL_INK[shade]))])),
    }])),
};

const original = { white: '#fff', black: '#000', ...Object.fromEntries([...NEUTRALS, ...CHROMATICS].map((family) => [family, palette[family]])) };

const backgroundNames = (isSolid) => [...NEUTRALS, ...CHROMATICS].flatMap((family) => SHADES
    .filter((shade) => (shade >= SOLID_FROM) === isSolid)
    .map((shade) => [`${family}-${shade}`, true]));
const solidBackgrounds = Object.fromEntries([['black', true], ...backgroundNames(true)]);
const paleBackgrounds = Object.fromEntries([['white', true], ...backgroundNames(false)]);

const solid = (colour) => colour.replace('<alpha-value>', '1');

/* For inline styles, charts and component CSS that cannot use a colour class. They exist in
 * dark only: every use carries the light colour as its fallback, var(--tone-line, #e5e7eb),
 * so in light the page reads the literal it always had. */
const toneVariables = {
    '--tone-canvas': CANVAS,
    '--tone-subtle': NEUTRAL_SURFACE[50],
    '--tone-fill': NEUTRAL_SURFACE[100],
    '--tone-fill-strong': NEUTRAL_SURFACE[200],
    '--tone-line': NEUTRAL_LINE[200],
    '--tone-line-strong': NEUTRAL_LINE[300],
    '--tone-ink': NEUTRAL_INK[900],
    '--tone-ink-body': NEUTRAL_INK[700],
    '--tone-ink-soft': NEUTRAL_INK[500],
    '--tone-ink-faint': NEUTRAL_INK[400],
};
const noToneVariables = Object.fromEntries(Object.keys(toneVariables).map((name) => [name, 'initial']));

/*
 * --_zl and --_zd hold the tone of the zone: dark under html.dark, light again inside
 * .tone-light. A light background takes the tone of its zone instead of always going dark,
 * so a preview of customer-facing content marked tone-light stays light all the way down.
 * A light zone takes the tone variables away again, so their light fallbacks apply, and
 * starts from the page's own text colour, because inherited text arrives already dark.
 */
const SWITCHES = {
    light: { '--_l': 'initial', '--_d': ' ' },
    dark: { '--_l': ' ', '--_d': 'initial' },
    zone: { '--_l': 'var(--_zl)', '--_d': 'var(--_zd)' },
};
const ZONES = {
    light: { '--_zl': 'initial', '--_zd': ' ' },
    dark: { '--_zl': ' ', '--_zd': 'initial' },
};

const isFaint = (modifier) => {
    const amount = parseFloat(String(modifier ?? '').replace(/^\[/, ''));
    return !Number.isNaN(amount) && (amount <= 1 ? amount * 100 : amount) < 50;
};

const darkView = plugin(({ addBase, addUtilities, addVariant, matchUtilities }) => {
    addVariant('night', '&:is(.dark *)');
    addBase({
        ':root': { '--_d': ' ' },
        '.dark': { ...SWITCHES.dark, ...ZONES.dark, 'color-scheme': 'dark', ...toneVariables },
        ':where(.dark) input, :where(.dark) textarea, :where(.dark) select': { 'background-color': solid(surface.white) },
        ':where(.dark .tone-light), :where(.dark .tone-dark)': { color: solid(ink.slate[700]) },
    });
    addUtilities({
        '.dark .tone-light': { ...SWITCHES.light, ...ZONES.light, 'color-scheme': 'light', ...noToneVariables },
        '.dark .tone-dark': { ...SWITCHES.dark, ...ZONES.dark, 'color-scheme': 'dark', ...toneVariables },
    });
    [[solidBackgrounds, SWITCHES.light], [paleBackgrounds, SWITCHES.zone]].forEach(([values, switches]) => {
        const companion = (value, { modifier }) => (isFaint(modifier) ? null : { '.dark &': switches });
        matchUtilities({ bg: companion, from: companion }, { values, type: 'lookup', modifiers: 'any' });
    });
});

module.exports = {
    ...base,
    safelist: [...(base.safelist ?? []), 'dark', 'tone-light', 'tone-dark'],
    theme: {
        ...base.theme,
        extend: {
            ...base.theme.extend,
            textColor: ink,
            placeholderColor: ink,
            textDecorationColor: ink,
            caretColor: ink,
            accentColor: ink,
            fill: ink,
            stroke: ink,
            backgroundColor: background,
            gradientColorStops: surface,
            ringOffsetColor: surface,
            boxShadowColor: original,
            borderColor: border,
            ringColor: line,
            outlineColor: line,
        },
    },
    plugins: [...base.plugins, darkView],
    darkView: { CANVAS, canvas, contrast, toRgb, ink, line, surface, NEUTRAL_INK, NEUTRAL_LINE, NEUTRAL_SURFACE },
};
