/**
 * Pick white or dark text from a colour's relative luminance.
 * The same comparison as TenantBrandingResolver::contrast.
 */
export function contrastText(hex) {
    if (!/^#[0-9A-Fa-f]{6}$/.test(hex)) {
        return 'white';
    }

    const channel = (value) => {
        const color = value / 255;

        return color <= 0.04045 ? color / 12.92 : ((color + 0.055) / 1.055) ** 2.4;
    };

    const luminance =
        0.2126 * channel(parseInt(hex.slice(1, 3), 16)) +
        0.7152 * channel(parseInt(hex.slice(3, 5), 16)) +
        0.0722 * channel(parseInt(hex.slice(5, 7), 16));
    const againstWhite = 1.05 / (luminance + 0.05);
    const againstBlack = (luminance + 0.05) / 0.05;

    return againstBlack >= againstWhite ? 'black' : 'white';
}
