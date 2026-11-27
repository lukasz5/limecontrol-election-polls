"""Small streaming reader for the official one-sheet KBW OpenXML workbooks.

The older exports use sparse cells. Preserve the original Excel column address.
"""
import io
import re
import xml.etree.ElementTree as ET
from functools import lru_cache
from zipfile import ZipFile

XML = "{http://schemas.openxmlformats.org/spreadsheetml/2006/main}"


@lru_cache(maxsize=10000)
def column(letters):
    result = 0
    for letter in letters:
        result = result * 26 + ord(letter) - 64
    return result - 1


def sheet(workbook, number=1):
    """Yield sparse dictionaries keyed by zero-based column number."""
    with ZipFile(workbook) as book:
        strings = []
        if "xl/sharedStrings.xml" in book.namelist():
            with book.open("xl/sharedStrings.xml") as file:
                for _, node in ET.iterparse(file, events=("end",)):
                    if node.tag == XML + "si":
                        strings.append("".join(t.text or "" for t in node.iter(XML + "t")))
                        node.clear()
        with book.open(f"xl/worksheets/sheet{number}.xml") as file:
            for _, row in ET.iterparse(file, events=("end",)):
                if row.tag != XML + "row":
                    continue
                values = {}
                for cell in row:
                    value = cell.findtext(XML + "v", "")
                    if cell.get("t") == "s" and value:
                        value = strings[int(value)]
                    elif cell.get("t") == "inlineStr":
                        value = "".join(t.text or "" for t in cell.iter(XML + "t"))
                    if value != "":
                        values[column(cell.get("r").rstrip("0123456789"))] = value.strip()
                row.clear()
                if values:
                    yield values


def records(workbook):
    rows = sheet(workbook)
    header = {k: " ".join(v.split()) for k, v in next(rows).items()}
    for row in rows:
        yield {header[k]: v for k, v in row.items() if k in header}
