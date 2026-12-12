# Blank office files (1.97.0)

The files « New » makes for a Word, Excel or PowerPoint file when Collabora Online is set up (`Collabora::create`).
They were written by LibreOffice 24.2 from empty files, with no author, title nor date:

    soffice --headless --convert-to docx blank.txt    # an empty text file
    soffice --headless --convert-to xlsx blank.csv    # a CSV holding one empty line
    soffice --headless --convert-to pptx blank.odp    # an OpenDocument presentation with one empty page

`tests/more/collabora.php` checks that their `docProps/core.xml` names no one and holds no date.
