// Reserve table footer space for the fixed signatures and company address.
// The table header still repeats above content on every printed sheet.
// Override the inline screen styles captured by createPrintSnapshot.
export const deliveryNotePrintStyles = `
@page { size: A4; margin: 10mm; }
.document-page-frame { width: 182mm; border-collapse: collapse; border-spacing: 0; table-layout: fixed; }
.document-page-frame > thead { display: table-header-group; }
.document-page-frame > tfoot { display: table-footer-group; }
.document-page-frame > tbody > tr { break-inside: auto !important; page-break-inside: auto !important; }
.document-page-frame > thead > tr > td,
.document-page-frame > tbody > tr > td,
.document-page-frame > tfoot > tr > td { padding: 0; border: 0; }
.delivery-note { width: 182mm !important; height: auto !important; min-height: 0 !important; }
.delivery-note .note-page { display: block !important; height: auto !important; min-height: 0 !important; }
.letterhead { width: 182mm !important; height: auto !important; margin: 0 0 16px !important; }
.document-footer { width: 182mm !important; height: auto !important; margin: 0 !important; }
.document-footer .signatures { margin-top: 0 !important; }
.company-footer { width: 182mm !important; height: auto !important; margin: 0 !important; padding: 16px 0 0 !important; }
.letterhead img, .company-footer img { display: block !important; width: 100% !important; height: auto !important; }
.delivery-note .serial-appendix { height: auto !important; margin-top: 20px !important; }
@media print {
  .document-footer-space { height: 70mm; }
  .document-footer { position: fixed !important; bottom: 0 !important; left: 0 !important; }
}
`;
