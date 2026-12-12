/*
 * Transaction form: shows the fields that fit the chosen type and offers only matching choices
 * (income → accounts and income categories; expense → accounts and cards, expense categories; transfer →
 * from/to). Hidden fields are disabled so they are not submitted. Convenience only: the server applies every
 * rule again, and without JavaScript all fields stay visible.
 */
export function initTransactionForm(root) {
    root.querySelectorAll('[data-txn-form]').forEach((form) => {
        const typeInput = form.querySelector('input[name="type"]');
        if (!typeInput) {
            return;
        }

        const apply = () => {
            const type = typeInput.value || 'expense';

            form.querySelectorAll('[data-show-for]').forEach((group) => {
                const visible = group.dataset.showFor.split(' ').includes(type);
                group.hidden = !visible;
                group.querySelectorAll('input, select, textarea').forEach((control) => {
                    control.disabled = !visible;
                });
            });

            const category = form.querySelector('select[name="category_id"]');
            if (category) {
                const kind = type === 'income' ? 'income' : 'expense';
                filterOptions(category, (option) => option.dataset.kind === kind);
            }

            const holding = form.querySelector('select[name="holding"]');
            if (holding) {
                filterOptions(holding, (option) => type !== 'income' || option.dataset.kind === 'account');
            }
        };

        typeInput.addEventListener('change', apply);
        apply();
    });
}

function filterOptions(select, keep) {
    select.querySelectorAll('option[data-kind]').forEach((option) => {
        const allowed = keep(option);
        option.hidden = !allowed;
        option.disabled = !allowed;
        if (!allowed && option.selected) {
            select.value = '';
        }
    });
    select.querySelectorAll('optgroup').forEach((group) => {
        group.hidden = ![...group.querySelectorAll('option')].some((option) => !option.hidden);
    });
}
