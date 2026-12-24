// On a phone a date field opens the phone's own date picker. The field keeps showing the date the way the app writes it.
// The value has no timezone, like the calendar's: the server reads it in the account's own zone.
window.usePhoneDatePicker = (root, picker) => {
    const shown = root.querySelector("[x-ref='button']")

    if (!window.phoneScreen.matches || !window.matchMedia('(pointer: coarse)').matches || !shown?.hasAttribute('x-on:click')) {
        return
    }

    const hasTime = root.querySelector("[x-model\\.debounce='hour']") !== null
    const input = document.createElement('input')

    input.type = hasTime ? 'datetime-local' : 'date'
    input.className = 'fi-phone-date'
    input.id = shown.id
    shown.removeAttribute('id')
    shown.tabIndex = -1
    shown.ariaHidden = 'true'

    const toInput = (value) => (value ? value.replace(' ', 'T').slice(0, hasTime ? 16 : 10) : '')
    const show = () => (input.value = toInput(picker.state))

    input.min = toInput(root.querySelector("[x-ref='minDate']").value)
    input.max = toInput(root.querySelector("[x-ref='maxDate']").value)
    input.addEventListener('change', () => {
        picker.state = input.value ? `${input.value.replace('T', ' ')}${hasTime ? ':00' : ' 00:00:00'}` : null
    })

    picker.$watch('state', show)
    show()
    shown.after(input)
}
