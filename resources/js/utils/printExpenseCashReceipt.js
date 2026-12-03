import { createApp, nextTick } from 'vue';
import ExpenseCashReceipt from '../components/print/ExpenseCashReceipt.vue';
import { printVueDocument } from './printDocument';

export async function printExpenseCashReceipt(expense, labels, locale) {
    if (expense?.status !== 'paid' || expense.payment?.method !== 'cash') return;
    const printWindow = window.open('', '_blank');
    if (!printWindow) throw new Error(labels.popup);
    const host = document.createElement('div');
    host.style.cssText = 'position:fixed;left:-10000px;top:0;width:190mm;pointer-events:none';
    document.body.append(host);
    const app = createApp(ExpenseCashReceipt, { expense, labels, locale });
    try {
        app.mount(host);
        await nextTick();
        await printVueDocument(host.firstElementChild, {
            printWindow, title: `${labels.cashTitle} ${expense.expense_number}`, buttonLabel: labels.printButton,
            pageSize: 'A5 landscape', margin: '10mm',
        });
    } catch (error) {
        if (!printWindow.closed) printWindow.close();
        throw error;
    } finally {
        app.unmount(); host.remove();
    }
}
