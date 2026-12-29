// The same phone the panel's `max-sm` rules know: a narrow screen, or a phone on its side (vite.config.js).
window.phoneScreen = window.matchMedia('(width < 40rem), (width < 64rem) and (height < 30rem)')

// On a touch screen or a narrow window a focused search box zooms the page and the keyboard covers the menu.
window.avoidsSearchFocus = () => window.phoneScreen.matches || window.matchMedia('(pointer: coarse)').matches
