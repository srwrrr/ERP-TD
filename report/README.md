# Internship report (LaTeX)

## Build

**Overleaf (easiest):** zip the `report/` folder, then New Project → Upload Project. Compiler: pdfLaTeX (Menu →
Settings). Overleaf runs Biber for the bibliography automatically.

**Locally with Docker (no TeX install needed), from the `report/` folder in Git Bash:**

```
docker build -t erp-report .
MSYS_NO_PATHCONV=1 docker run --rm -v "$(pwd -W):/work" -w /work erp-report latexmk -g -pdf -interaction=nonstopmode main.tex
```

The image is TeX Live (medium) plus `pgfgantt`, `cleveref` and `biblatex-ieee`. The report compiles cleanly to 54
pages (last checked 2026-11-24), and all references and citations resolve.

## Structure

| File | Content |
|---|---|
| `config.tex` | **Your details**: name, ID, supervisors, company, dates. Fill these first. |
| `frontmatter/` | Title page, letter of transmittal, declaration, acknowledgement, abstract |
| `chapters/01-introduction.tex` | Company, internship phases, problem, objectives, scope, contributions |
| `chapters/02-literature.tex` | Literature review and related courses |
| `chapters/03-project-management.tex` | WBS, Gantt chart, costing, risks |
| `chapters/04-methodology.tex` | Approach, development practice, evaluation method, tools |
| `chapters/05-body.tex` | Observed system, requirements, feasibility, design (5 diagrams), implementation, screens, testing |
| `chapters/06-results.tex` | Evaluation results, requirement status, threats to validity |
| `chapters/07-impact.tex` | Sustainability and social impact |
| `chapters/08-lessons.tex` | Lessons learned |
| `chapters/09-future-work.tex` | Future work and conclusion |
| `chapters/appendix.tex` | Default rules, how to reproduce |
| `references.bib` | Bibliography (**verify every entry**) |
| `figures/` | Screenshots (synthetic data) |

## Before you submit: checklist

Every `\todo{…}` shows up in **red** in the PDF. Search the source for `todo` to find them all.

1. **`config.tex`**: your name, ID, programme, supervisors, company's registered name, dates.
2. **Chapter 1**: describe the company and your role in your own words.
3. **Acknowledgement**: write it yourself.
4. **Declaration**: check your university's rule on disclosing AI assistance, and adjust the sentence.
5. **Chapter 2**: replace the placeholder course names with your real course codes and titles.
6. **References**: open and check **every** entry in `references.bib` (authors, title, year, venue, pages) and read
   at least the abstract. Delete any you cannot verify. I wrote them from memory of well-known works. They are very
   likely correct, but you are the one citing them.
7. **Chapter 3**: confirm the September/October/early-November dates; fill in hours and costs.
8. **Chapter 5**: retake the item list and item page screenshots so they show the review bar and stock cards.
9. **Chapter 6**: NFR-3 is measured at 1,569 items and *estimated* at 5,000. Keep the word "estimate" if you rephrase it.
10. **Chapter 8**: rewrite the lessons in your own voice and add your own, especially from the orientation month.
11. Compare the page layout (margins, fonts, heading style, page numbering) with the IUB sample report and with any
    template your department requires.

## Honesty notes kept in the text

- The schedule is the real one: September orientation, October CQARS, November ERP and Item Quality, December
  evaluation and report. Dates from 14 November come from the git history.
- The evaluation's perfect scores are presented as a **correctness** result, together with the blind spots and the
  threats to validity. Keep it that way. Do not drop the blind-spot results.
- Only the "name 50–60 characters" house-style value comes from Sors. The other thresholds are project defaults, and
  the text says so.
