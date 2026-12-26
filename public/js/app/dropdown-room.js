// Filament measures a `size` dropdown while its panel is still hidden, so near the window edge it never flips above
// its button and stays a strip. Dropping the height cap once it is open makes it measure again.
document.addEventListener(
    'dropdown-opened',
    ({ target }) => {
        if (target.getAttributeNames().some((name) => name.startsWith('x-float') && name.includes('.size'))) {
            target.style.maxHeight = ''
        }
    },
    true,
)
