# TODO of dolibarr-pdfform

Steps in progress only. Update after each completed step, purge once
done: completed work lives in the git history and in the action log.
Anything not yet actionable goes to the issue tracker.

- [ ] Owner action (not automatable through the API): set the
      MISTRAL_API_KEY repository secret for the AI analysis workflow
      (NFR-8); until then the workflow fails explicitly on purpose.
- [ ] Scanned PDFs (image-only) through the modAi file-to-text
      conversion on explicit request (FR-6 text-PDF extraction is done).
- [ ] Owner action: check the module number 109000 is unused on the
      target Dolibarr instance.
