import type { CSSProperties } from 'react';

export interface ShopColors {
    primary_color?: string | null;
    accent_color?: string | null;
}

const HEX_COLOR = /^#[0-9A-Fa-f]{6}$/;

/** Cuánto del color base lleva cada tono; el resto se completa con blanco (claros) o negro (oscuros). */
const LIGHT_SHADES: Record<number, number> = { 50: 5, 100: 10, 200: 22, 300: 38, 400: 60, 500: 80 };
const DARK_SHADES: Record<number, number> = { 700: 85, 800: 70, 900: 55 };

function shades(family: string, color: string): Record<string, string> {
    const vars: Record<string, string> = { [`--color-${family}-600`]: color };

    for (const [shade, percent] of Object.entries(LIGHT_SHADES)) {
        vars[`--color-${family}-${shade}`] = `color-mix(in oklab, ${color} ${percent}%, white)`;
    }

    for (const [shade, percent] of Object.entries(DARK_SHADES)) {
        vars[`--color-${family}-${shade}`] = `color-mix(in oklab, ${color} ${percent}%, black)`;
    }

    return vars;
}

/**
 * Variables CSS que reemplazan la paleta violeta/índigo de la tienda por los colores de la empresa.
 * Sin color válido no devuelve nada y la tienda conserva su aspecto de siempre.
 */
export function shopThemeStyle(colors?: ShopColors | null): CSSProperties | undefined {
    const vars: Record<string, string> = {};

    if (colors?.primary_color && HEX_COLOR.test(colors.primary_color)) {
        Object.assign(vars, shades('violet', colors.primary_color));
    }

    if (colors?.accent_color && HEX_COLOR.test(colors.accent_color)) {
        Object.assign(vars, shades('indigo', colors.accent_color));
    }

    return Object.keys(vars).length > 0 ? (vars as CSSProperties) : undefined;
}
