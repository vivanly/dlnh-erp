<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #e8edf4; color: #17283e; font: 10pt/1.45 Arial, sans-serif; }
    .toolbar { max-width: 210mm; margin: 16px auto 10px; text-align: right; }
    .toolbar button { border: 0; background: #2456a4; color: white; padding: 10px 20px; font-weight: bold; cursor: pointer; }
    .document { width: 210mm; max-width: 100%; margin: 0 auto 24px; padding: 14mm 15mm; background: white; }
    .brand { display: flex; align-items: center; gap: 12px; }
    .brand img { width: 80px; height: 80px; object-fit: contain; }
    .brand strong { font-size: 11pt; }
    h1 { margin: 16px 0; text-align: center; font-size: 16pt; }
    .meta { border-top: 2px solid #2456a4; padding-top: 10px; }
    .meta p { margin: 4px 0; overflow-wrap: anywhere; }
    .cancelled { margin: 12px 0; padding: 8px; border: 1px solid #be123c; color: #9f1239; }
    table { width: 100%; margin-top: 16px; border-collapse: collapse; table-layout: fixed; font-size: 10pt; }
    th, td { border: 1px solid #b8c5d5; padding: 6px; vertical-align: top; overflow-wrap: anywhere; }
    th { background: #edf3fa; font-size: 9pt; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; page-break-inside: avoid; }
    .subline { display: block; color: #52657a; font-size: 9pt; }
    .right { text-align: right; }
    .signatures { display: flex; gap: 12px; margin-top: 22px; text-align: center; break-inside: avoid; page-break-inside: avoid; }
    .signatures div { flex: 1; min-height: 85px; }
    .signatures span { display: block; color: #64748b; font-size: 9pt; font-style: italic; }
    @page { size: A4; margin: 12mm; }
    @media print {
        body { background: white; }
        .toolbar { display: none; }
        .document { width: auto; max-width: none; margin: 0; padding: 0; }
    }
</style>
