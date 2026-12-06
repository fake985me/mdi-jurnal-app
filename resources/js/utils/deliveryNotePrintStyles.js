// Keep the delivery note in normal print flow so browser page margins and
// available page height determine where the serial appendix continues.
export const deliveryNotePrintStyles = `
.document-page-frame { width: 100%; border-collapse: collapse; border-spacing: 0; table-layout: fixed; }
.document-page-frame > thead { display: table-header-group; }
.document-page-frame > tfoot { display: table-footer-group; }
.document-page-frame > tbody > tr { break-inside: auto !important; page-break-inside: auto !important; }
.document-page-frame > thead > tr > td,
.document-page-frame > tbody > tr > td,
.document-page-frame > tfoot > tr > td { padding: 0; border: 0; }
.delivery-note { width: 100% !important; height: auto !important; min-height: 0 !important; }
.delivery-note .note-page { position: static !important; display: flex !important; flex-direction: column !important; height: auto !important; min-height: 100vh !important; overflow: visible !important; }
.letterhead { width: 100% !important; height: auto !important; margin: 0 0 16px !important; }
.document-footer { position: static !important; width: 100% !important; height: auto !important; margin: auto 0 0 !important; }
.document-footer .signatures { margin-top: 0 !important; }
.company-footer { width: 100% !important; height: auto !important; margin: 0 !important; }
.letterhead img, .company-footer img { display: block !important; width: 100% !important; height: auto !important; }
.delivery-note .serial-appendix { height: auto !important; margin-top: 20px !important; }
.delivery-note .serial-appendix--next-page { break-before: page !important; page-break-before: always !important; }
@media print { .document-footer-space { height: 18mm; } .company-footer { position: fixed !important; right: 0 !important; bottom: 0 !important; left: 0 !important; } }
`;
