/*
 * One-time code input (<x-form.otp>): six single-digit boxes that fill one hidden "code" field.
 * Typing moves to the next box, Backspace to the previous one, and a pasted code fills every box.
 * The code is sent only with the form; it is never stored in the page or the browser.
 */
export function initOtp(root) {
    root.querySelectorAll('[data-otp]').forEach((group) => {
        const boxes = [...group.querySelectorAll('input[data-otp-digit]')];
        const target = group.querySelector('input[data-otp-value]');
        const sync = () => {
            target.value = boxes.map((box) => box.value).join('');
        };

        boxes.forEach((box, index) => {
            box.addEventListener('input', () => {
                box.value = box.value.replace(/\D/g, '').slice(0, 1);
                if (box.value && boxes[index + 1]) {
                    boxes[index + 1].focus();
                }
                sync();
            });
            box.addEventListener('keydown', (event) => {
                if (event.key === 'Backspace' && !box.value && boxes[index - 1]) {
                    boxes[index - 1].focus();
                }
            });
            box.addEventListener('paste', (event) => {
                const digits = (event.clipboardData?.getData('text') ?? '').replace(/\D/g, '').slice(0, boxes.length);
                if (!digits) {
                    return;
                }
                event.preventDefault();
                boxes.forEach((b, i) => {
                    b.value = digits[i] ?? '';
                });
                boxes[Math.min(digits.length, boxes.length) - 1].focus();
                sync();
            });
        });
    });
}
