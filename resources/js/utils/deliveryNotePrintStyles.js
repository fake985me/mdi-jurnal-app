export const deliveryNotePrintStyles = `
@page { size: A4; margin: 14mm; }
.delivery-note { width: 182mm !important; height: auto !important; min-height: 0 !important; }
.delivery-note .note-page { display: flex !important; flex-direction: column !important; width: 182mm !important; height: 268mm !important; min-height: 268mm !important; margin: 0 !important; break-after: page !important; page-break-after: always !important; break-inside: avoid !important; }
.delivery-note .note-page:last-child { break-after: auto !important; page-break-after: auto !important; }
.note-body { flex: 1 !important; height: auto !important; min-height: 0 !important; }
.letterhead, .document-footer, .company-footer { flex-shrink: 0 !important; position: static !important; height: auto !important; }
.letterhead { margin: 0 0 16px !important; }
.company-footer { margin: 18px 0 0 !important; }
.document-footer { margin: 0 !important; }
.letterhead img, .company-footer img { width: 100% !important; height: auto !important; }
.serial-appendix { margin: 0 !important; height: auto !important; }
`;
