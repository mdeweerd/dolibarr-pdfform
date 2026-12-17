#!/usr/bin/env python3
"""Generate class/pdfformtags.class.php from the official Dolibarr sources.

The tag dictionary (FR-8) is extracted from getCommonSubstitutionArray()
of htdocs/core/lib/functions.lib.php (the families and the element-specific
blocks of the same function) plus the recurring-invoice tags of the
Facture class, on the pinned analysis ref (branch 24.0, see the header of
the generated file). The generator is deterministic: same sources in,
byte-identical file out.

Usage:
    python3 tools/pdfform_check/gen_tag_dictionary.py [--htdocs DIR]

    --htdocs DIR   Dolibarr htdocs directory holding the sources.
                   Default: dolibarr/htdocs (the layout of the analyse job).
"""

import argparse
import re
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]

CATEGORIES_PHP_HEADER = """<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \\file        class/pdfformtags.class.php
 * \\ingroup     pdfform
 * \\brief       Dictionary of the Dolibarr substitution tags, by
 *              category (FR-8 of docs/SPECIFICATION.md).
 *
 *              GENERATED FILE - do not edit: regenerate it with
 *              tools/pdfform_check/gen_tag_dictionary.py after a bump
 *              of the pinned analysis ref (DOLIBARR_REF). The
 *              generator reads the Dolibarr sources and writes this
 *              file byte-identically for the same sources.
 *
 *              Origin: {origin}
 */

/**
 * Dictionary of the Dolibarr substitution tags, grouped by category.
 *
 * The tags are the substitution keys getCommonSubstitutionArray() of
 * the core knows, plus the recurring-invoice keys of the Facture
 * class, on the pinned analysis ref. A tag can appear in several
 * categories: the core resolves it in each of them.
 */
final class PdfFormTags
{{
\t/** Dolibarr ref the dictionary was extracted from. */
\tconst SOURCE_REF = '{source_ref}';

\t/**
\t * Categories of the dictionary: category key, sorted tag list.
\t *
\t * @var array<string, list<string>>
\t */
\tprivate const CATEGORIES = {categories_php};

\t/**
\t * The categories of the dictionary: category key, tag list.
\t *
\t * @return array<string, list<string>> Sorted by category key
\t */
\tpublic static function getCategories()
\t{{
\t\treturn self::CATEGORIES;
\t}}

\t/**
\t * Every tag of the dictionary, unique and sorted.
\t *
\t * @return list<string>
\t */
\tpublic static function getAllTags()
\t{{
\t\t$all = array();
\t\tforeach (self::CATEGORIES as $tags) {{
\t\t\tforeach ($tags as $tag) {{
\t\t\t\t$all[$tag] = true;
\t\t\t}}
\t\t}}
\t\t$all = array_keys($all);
\t\tsort($all);
\t\treturn $all;
\t}}

\t/**
\t * The category of a tag: the first category of the dictionary
\t * listing it, or null when the tag is unknown.
\t *
\t * @param string $tag Tag with its underscores, for example __ID__
\t * @return string|null
\t */
\tpublic static function getCategoryOf($tag)
\t{{
\t\tforeach (self::CATEGORIES as $category => $tags) {{
\t\t\tif (in_array($tag, $tags)) {{
\t\t\t\treturn $category;
\t\t\t}}
\t\t}}
\t\treturn null;
\t}}
}}
"""

TAG = re.compile(r"'(__[A-Z0-9_]+__)'")
FAMILY = re.compile(r"in_array\('([a-z]+)', \$(?:exclude|include)\)")

CANON = {
    'facture': 'invoice', 'fichinter': 'intervention', 'commande': 'order',
    'contrat': 'contract', 'invoice_supplier': 'supplier_invoice',
    'order_supplier': 'supplier_order', 'payment_supplier': 'supplier_payment',
    'supplier_proposal': 'supplier_proposal', 'action': 'agenda',
    'conferenceorboothattendee': 'attendee', 'adherent': 'member',
}


def canon(name):
    return CANON.get(name, name)


def extract_function(text, marker):
    """Return a function source from its def marker to its closing brace."""
    idx = text.index(marker)
    depth = 0
    started = False
    out = []
    for ch in text[idx:]:
        out.append(ch)
        if ch == '{':
            depth += 1
            started = True
        elif ch == '}':
            depth -= 1
            if started and depth == 0:
                break
    return ''.join(out)


def force_category(tag, default_cat):
    """A few tag families always belong to their own category."""
    for prefix, cat in (
        ('__THIRDPARTY_', 'thirdparty'), ('__MEMBER_', 'member'),
        ('__TICKET_', 'ticket'), ('__CANDIDATE_', 'recruitment'),
        ('__CONTRACT_', 'contract'), ('__PROJECT_', 'project'),
        ('__USER_', 'user'), ('__MYCOMPANY_', 'mycompany'),
        ('__INVOICE_', 'invoice'), ('__HOLIDAY_', 'holiday'),
    ):
        if tag.startswith(prefix):
            return cat
    return default_cat


def extract_from_common_array(source):
    """Extract the categories of getCommonSubstitutionArray()."""
    func = extract_function(source, 'function getCommonSubstitutionArray(')
    categories = {}
    order = []

    def add(cat, tag):
        if cat not in categories:
            categories[cat] = []
            order.append(cat)
        if tag not in categories[cat]:
            categories[cat].append(tag)

    stack = []  # (depth after the opening line, category)
    depth = 0
    for line in func.split('\n'):
        opens = line.count('{')
        closes = line.count('}')
        while stack and depth - closes < stack[-1][0]:
            stack.pop()
        depth += opens - closes
        fm = FAMILY.search(line)
        em = re.search(r"isModEnabled\(\"?([a-z]+)\"?\)", line)
        e2 = re.search(r"\$object->element == '?\"?([a-z_]+)\"?'?", line)
        if opens > closes and (fm or em or e2):
            cat = canon((fm or em or e2).group(1))
            stack.append((depth, cat))
        elif stack:
            cat = stack[-1][1]
        elif fm:
            cat = canon(fm.group(1))
        else:
            cat = 'object'
        for tag in TAG.findall(line):
            if tag != '__ALL_TAGS__':
                add(force_category(tag, cat), tag)
    return categories, order


def extract_from_facture(source):
    """Extract the recurring-invoice tags of the Facture class."""
    return sorted(set(TAG.findall(source)))


def emit_php(categories, order, source_ref):
    lines = ['[']
    for cat in sorted(categories):
        lines.append("\t\t'%s' => [" % cat)
        for tag in categories[cat]:
            lines.append("\t\t\t'%s'," % tag)
        lines.append("\t\t],")
    lines.append('\t]')
    categories_php = '\n'.join(lines)

    origin = (
        'Dolibarr branch 24.0 (commit %s), '
        'htdocs/core/lib/functions.lib.php (getCommonSubstitutionArray()), '
        'htdocs/compta/facture/class/facture.class.php '
        '(recurring invoice tags).' % source_ref
    )
    content = CATEGORIES_PHP_HEADER.format(
        origin=origin, source_ref=source_ref, categories_php=categories_php
    )
    if not content.endswith('\n'):
        content += '\n'
    return content


def main():
    parser = argparse.ArgumentParser(
        description='Generate class/pdfformtags.class.php from Dolibarr sources.')
    parser.add_argument('--htdocs', default='dolibarr/htdocs',
                        help='Dolibarr htdocs directory (default: dolibarr/htdocs)')
    parser.add_argument('--source-ref', default='24.0',
                        help='Dolibarr ref the sources were read from')
    parser.add_argument('--check', action='store_true',
                        help='verify the generated file is up to date, write nothing')
    args = parser.parse_args()

    htdocs = Path(args.htdocs)
    functions = htdocs / 'core' / 'lib' / 'functions.lib.php'
    facture = htdocs / 'compta' / 'facture' / 'class' / 'facture.class.php'
    for path in (functions, facture):
        if not path.is_file():
            print('Missing source file: %s' % path, file=sys.stderr)
            return 2

    categories, _ = extract_from_common_array(functions.read_text(encoding='utf-8'))
    for tag in extract_from_facture(facture.read_text(encoding='utf-8')):
        if tag not in categories.get('invoice', []):
            categories.setdefault('invoice', []).append(tag)
    for cat in categories:
        categories[cat] = sorted(set(categories[cat]))

    content = emit_php(categories, sorted(categories), args.source_ref)
    target = REPO_ROOT / 'class' / 'pdfformtags.class.php'
    if args.check:
        current = target.read_text(encoding='utf-8') if target.is_file() else None
        if current != content:
            print('Out of date: %s (rerun the generator)' % target, file=sys.stderr)
            return 1
        print('Up to date: %s (%d tags)' % (target, sum(len(v) for v in categories.values())))
        return 0
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(content, encoding='utf-8')
    total = sum(len(v) for v in categories.values())
    print('Written: %s (%d categories, %d tags)' % (target, len(categories), total))
    return 0


if __name__ == '__main__':
    sys.exit(main())
