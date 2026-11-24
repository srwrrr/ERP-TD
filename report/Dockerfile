# Builds the report without installing TeX on the host:
#   docker build -t erp-report report
#   docker run --rm -v "<path to report>:/work" -w /work erp-report latexmk -pdf main.tex
FROM texlive/texlive:latest-medium
RUN tlmgr install pgfgantt cleveref biblatex-ieee
