# TODO of dolibarr-pdfform

Steps in progress only. Update after each completed step, purge once
done: completed work lives in the git history and in the action log.
Anything not yet actionable goes to the issue tracker.

- [ ] Verify the first pipeline runs green on main (lint, analyse
      with its self-committed baselines, test with the page smoke);
      read the failure annotations if anything is red.
- [ ] Owner action (not automatable through the API): set the
      MISTRAL_API_KEY repository secret for the AI analysis workflow
      (NFR-8); until then the workflow fails explicitly on purpose.
- [ ] Append the bootstrap session entry to the action log
      (Action-Log page, outside this repository).
