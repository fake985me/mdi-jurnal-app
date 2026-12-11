import { waitForPrintAssets } from './printDocument';

// Measure actual A4 content, including wrapped text, logos and signatures.
export async function paginateDeliveryNote(root) {
  await waitForPrintAssets(root);
  const original = root.querySelector('.note-page');
  const header = original.querySelector('.letterhead');
  const companyFooter = original.querySelector('.company-footer');
  const signatures = original.querySelector('.document-footer');
  // Clones need an intrinsic aspect ratio even before their cached image loads.
  for (const image of [...header.querySelectorAll('img'), ...companyFooter.querySelectorAll('img')]) {
    if (image.naturalWidth && image.naturalHeight) {
      image.width = image.naturalWidth;
      image.height = image.naturalHeight;
    }
  }
  const body = original.querySelector('.note-body');
  const appendix = body.querySelector('.serial-appendix');
  appendix?.remove();
  const summary = [...body.children];
  root.replaceChildren();
  const pages = [];
  const newPage = (withSignatures = Boolean(appendix) && !pages.length) => {
    const page = original.cloneNode(false);
    const content = body.cloneNode(false);
    page.append(header.cloneNode(true), content);
    if (withSignatures) page.append(signatures.cloneNode(true));
    page.append(companyFooter.cloneNode(true));
    root.append(page);
    pages.push(page);
    return content;
  };
  let content = newPage();
  const fits = () => content.scrollHeight <= content.clientHeight + 1;
  const appendTable = (table, keepTogether = true) => {
    content.append(table);
    if (fits()) return;
    table.remove();
    // Keep a whole box together when it fits on a fresh attachment sheet.
    if (keepTogether && content.children.length) content = newPage();
    content.append(table);
    if (fits()) return;
    const rows = [...table.tBodies[0].rows];
    rows.forEach(row => row.remove());
    let part = table;
    for (const row of rows) {
      part.tBodies[0].append(row);
      if (!fits() && part.tBodies[0].rows.length > 1) {
        row.remove();
        content = newPage();
        part = table.cloneNode(true);
        part.tBodies[0].replaceChildren(row);
        content.append(part);
      }
    }
  };
  for (const block of summary) {
    if (block.matches('table.items')) appendTable(block, false);
    else {
      content.append(block);
      if (!fits() && content.children.length > 1) {
        block.remove(); content = newPage(); content.append(block);
      }
    }
  }
  if (appendix) {
    content.append(appendix);
    if (!fits()) {
      appendix.remove();
      content = newPage();
      for (const table of [...appendix.querySelectorAll('.serial-table')]) appendTable(table);
    }
  } else {
    // Without serial attachments, the recipient signs after the final goods row.
    const finalSignatures = signatures.cloneNode(true);
    content.parentElement.insertBefore(finalSignatures, content.parentElement.querySelector('.company-footer'));
    if (!fits()) {
      const previous = content;
      content = newPage(true);
      // Carry the trailing goods rows with the signature block, preserving their
      // original numbers and repeating the table header on the final sheet.
      while (previous.scrollHeight > previous.clientHeight + 1 && previous.lastElementChild) {
        const block = previous.lastElementChild;
        if (block.matches('table.items') && block.tBodies[0].rows.length > 1) {
          let continuation = content.querySelector('.items');
          if (!continuation) {
            continuation = block.cloneNode(true);
            continuation.tBodies[0].replaceChildren();
            content.prepend(continuation);
          }
          continuation.tBodies[0].prepend(block.tBodies[0].lastElementChild);
        } else content.prepend(block);
      }
      finalSignatures.remove();
    }
  }
  root.dataset.pageCount = String(pages.length);
  return pages;
}
