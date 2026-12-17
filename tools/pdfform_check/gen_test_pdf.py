#!/usr/bin/env python3
"""Generate the AcroForm reference PDF of every Dolibarr tag (FR-8).

Reads the committed tag dictionary (class/pdfformtags.class.php) and
renders test/fixtures/pdfform_all_tags.pdf: one text field per unique
tag, named exactly like the tag (underscores included), grouped by
category, a section title per page. The PDF is plain ASCII, uses a
classic xref table and no compression, so the built-in engine of the
module and its tests can parse it with no dependency.

The generator is deterministic: same dictionary in, byte-identical
PDF out. Regenerate and recommit whenever the dictionary changes.

Usage:
    python3 tools/pdfform_check/gen_test_pdf.py [--check]
"""

import re
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]
DICTIONARY = REPO_ROOT / 'class' / 'pdfformtags.class.php'
TARGET = REPO_ROOT / 'test' / 'fixtures' / 'pdfform_all_tags.pdf'

PAGE_W, PAGE_H = 595, 842
MARGIN = 40
TITLE_Y = 806
FIRST_ROW_Y = 772
ROW_H = 21
LABEL_SIZE = 7
TITLE_SIZE = 12
FIELD_X1, FIELD_X2 = 262, 555
FIELD_H = 13


def read_categories(path):
    """Read the categories of the committed dictionary, in file order."""
    text = path.read_text(encoding='utf-8')
    m = re.search(r'private const CATEGORIES = \[(.*?)\n\t\];', text, re.S)
    if not m:
        raise SystemExit('CATEGORIES not found in %s' % path)
    categories = []
    for cm in re.finditer(r"'([a-z_]+)' => \[(.*?)\]", m.group(1), re.S):
        cat = cm.group(1)
        tags = re.findall(r"'(__[A-Z0-9_]+__)'", cm.group(2))
        categories.append((cat, tags))
    if not categories:
        raise SystemExit('no category found in %s' % path)
    return categories


def unique_by_category(categories):
    """Every tag once, under its first category of the dictionary."""
    seen = set()
    out = []
    for cat, tags in categories:
        kept = []
        for tag in tags:
            if tag not in seen:
                seen.add(tag)
                kept.append(tag)
        if kept:
            out.append((cat, kept))
    return out


def build_pdf(categories):
    """Render the reference PDF as ASCII bytes."""
    objects = {}  # number -> body (without the 'N 0 obj' / 'endobj')

    # Layout: pages of (category title, rows of (tag, field)).
    rows_per_page = (FIRST_ROW_Y - MARGIN) // ROW_H + 1
    pages = []
    for cat, tags in categories:
        for start in range(0, len(tags), rows_per_page):
            chunk = tags[start:start + rows_per_page]
            title = cat if start == 0 else '%s (continued)' % cat
            pages.append((title, chunk))

    field_objs = []  # (obj number, tag, page index)
    next_obj = 4  # 1 catalog, 2 pages, 3 font
    page_objs = []
    content_objs = []
    for page_idx, (title, tags) in enumerate(pages):
        page_obj = next_obj
        next_obj += 1
        content_obj = next_obj
        next_obj += 1
        page_objs.append(page_obj)
        content_objs.append(content_obj)
        for tag in tags:
            field_objs.append((next_obj, tag, page_idx))
            next_obj += 1

    acroform_obj = next_obj
    next_obj += 1

    objects[1] = ('<< /Type /Catalog /Pages 2 0 R /AcroForm %d 0 R >>' % acroform_obj)
    objects[2] = ('<< /Type /Pages /Kids [%s] /Count %d >>'
                  % (' '.join('%d 0 R' % o for o in page_objs), len(page_objs)))
    objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'

    for page_idx, (title, tags) in enumerate(pages):
        lines = ['BT /F1 %d Tf %d %d Td (%s) Tj ET' % (TITLE_SIZE, MARGIN, TITLE_Y, title)]
        for i, tag in enumerate(tags):
            ry = FIRST_ROW_Y - ROW_H * i
            lines.append('BT /F1 %d Tf %d %d Td (%s) Tj ET' % (LABEL_SIZE, MARGIN, ry, tag))
        stream = '\n'.join(lines)
        objects[content_objs[page_idx]] = (
            '<< /Length %d >>\nstream\n%s\nendstream' % (len(stream) + 1, stream))

    fields_of_page = {}
    for obj, tag, page_idx in field_objs:
        fields_of_page.setdefault(page_idx, []).append((obj, tag))

    for page_idx, (title, tags) in enumerate(pages):
        annots = ' '.join('%d 0 R' % o for o, _ in fields_of_page.get(page_idx, []))
        objects[page_objs[page_idx]] = (
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] '
            '/Resources << /Font << /F1 3 0 R >> >> '
            '/Contents %d 0 R /Annots [%s] >>'
            % (PAGE_W, PAGE_H, content_objs[page_idx], annots))

    rows_y_of = {}
    for page_idx, (title, tags) in enumerate(pages):
        for i, tag in enumerate(tags):
            rows_y_of[(page_idx, tag)] = FIRST_ROW_Y - ROW_H * i

    for obj, tag, page_idx in field_objs:
        y = rows_y_of[(page_idx, tag)]
        objects[obj] = (
            '<< /Type /Annot /Subtype /Widget /FT /Tx /T (%s) /V () '
            '/Rect [%d %d %d %d] /F 4 /P %d 0 R /DA (/F1 8 Tf 0 g) >>'
            % (tag, FIELD_X1, y - 2, FIELD_X2, y + FIELD_H, page_objs[page_idx]))

    objects[acroform_obj] = (
        '<< /Fields [%s] /NeedAppearances false /DA (/F1 8 Tf 0 g) '
        '/DR << /Font << /F1 3 0 R /Helv 3 0 R >> >> >>'
        % ' '.join('%d 0 R' % o for o, _, _ in field_objs))

    # Serialize: classic xref table, objects in numeric order.
    out = ['%PDF-1.4\n%////\n']
    offsets = {}
    position = len(out[0])
    for num in sorted(objects):
        offsets[num] = position
        body = '%d 0 obj\n%s\nendobj\n' % (num, objects[num])
        out.append(body)
        position += len(body)
    max_obj = max(objects)
    xref_pos = position
    xref = ['xref\n0 %d\n' % (max_obj + 1)]
    xref.append('0000000000 65535 f \n')
    for num in range(1, max_obj + 1):
        xref.append('%010d 00000 n \n' % offsets.get(num, 0))
    out.append(''.join(xref))
    out.append('trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n'
               % (max_obj + 1, xref_pos))
    return ''.join(out).encode('ascii')


def main():
    if '--check' in sys.argv:
        expect = build_pdf(unique_by_category(read_categories(DICTIONARY)))
        current = TARGET.read_bytes() if TARGET.is_file() else None
        if current != expect:
            print('Out of date: %s (rerun the generator)' % TARGET, file=sys.stderr)
            return 1
        print('Up to date: %s' % TARGET)
        return 0
    pdf = build_pdf(unique_by_category(read_categories(DICTIONARY)))
    TARGET.parent.mkdir(parents=True, exist_ok=True)
    TARGET.write_bytes(pdf)
    fields = pdf.count(b'/FT /Tx')
    print('Written: %s (%d bytes, %d fields)' % (TARGET, len(pdf), fields))
    return 0


if __name__ == '__main__':
    sys.exit(main())
