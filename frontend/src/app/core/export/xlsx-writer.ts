/**
 * Purpose: Builds a single-sheet OOXML workbook in memory with formula-safe text cells.
 * Boundaries:
 * - Emits no formulas, macros, external links, filesystem writes, or HTTP requests.
 */
import { formulaSafeText, xmlText } from './formula-safety';
import { createMemoryZip } from './zip-writer';

export function createXlsx(
  sheetName: string,
  rows: readonly (readonly string[])[],
): Uint8Array {
  const text = (value: string): Uint8Array =>
    new TextEncoder().encode(value);
  return createMemoryZip([
    { name: '[Content_Types].xml', bytes: text(contentTypes) },
    { name: '_rels/.rels', bytes: text(rootRelationships) },
    { name: 'docProps/app.xml', bytes: text(appProperties) },
    { name: 'docProps/core.xml', bytes: text(coreProperties) },
    { name: 'xl/workbook.xml', bytes: text(workbook(sheetName)) },
    {
      name: 'xl/_rels/workbook.xml.rels',
      bytes: text(workbookRelationships),
    },
    { name: 'xl/styles.xml', bytes: text(styles) },
    { name: 'xl/worksheets/sheet1.xml', bytes: text(worksheet(rows)) },
  ]);
}

function worksheet(rows: readonly (readonly string[])[]): string {
  const body = rows
    .map(
      (row, rowIndex) =>
        `<row r="${rowIndex + 1}">${row
          .map((value, columnIndex) =>
            inlineCell(columnIndex, rowIndex, value),
          )
          .join('')}</row>`,
    )
    .join('');
  return xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<sheetData>${body}</sheetData></worksheet>`);
}

function inlineCell(
  columnIndex: number,
  rowIndex: number,
  value: string,
): string {
  const reference = `${columnName(columnIndex)}${rowIndex + 1}`;
  const safe = xmlText(formulaSafeText(value));
  return `<c r="${reference}" t="inlineStr"><is><t xml:space="preserve">${safe}</t></is></c>`;
}

function columnName(index: number): string {
  let name = '';
  let cursor = index + 1;
  while (cursor > 0) {
    const remainder = (cursor - 1) % 26;
    name = String.fromCharCode(65 + remainder) + name;
    cursor = Math.floor((cursor - 1) / 26);
  }
  return name;
}

function workbook(sheetName: string): string {
  return xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
 xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="${xmlText(sheetName)}" sheetId="1" r:id="rId1"/></sheets>
</workbook>`);
}

function xml(value: string): string {
  return value.replaceAll('\n', '');
}

const contentTypes = xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>
<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>
</Types>`);

const rootRelationships = xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>
<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>
</Relationships>`);

const workbookRelationships = xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>`);

const styles = xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="1"><font><sz val="11"/><name val="Arial"/></font></fonts>
<fills count="1"><fill><patternFill patternType="none"/></fill></fills>
<borders count="1"><border/></borders>
<cellStyleXfs count="1"><xf/></cellStyleXfs>
<cellXfs count="1"><xf xfId="0"/></cellXfs>
</styleSheet>`);

const appProperties = xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"
 xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">
<Application>Dichiaro da me Community Local</Application></Properties>`);

const coreProperties = xml(`<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"
 xmlns:dc="http://purl.org/dc/elements/1.1/">
<dc:creator>Dichiaro da me Community Local</dc:creator>
<dc:title>Prospetto fiscale locale</dc:title></cp:coreProperties>`);
