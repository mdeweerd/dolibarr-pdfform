# TODO of dolibarr-pdfform

Steps in progress only. Update after each completed step, purge once
done: completed work lives in the git history and in the action log.
Anything not yet actionable goes to the issue tracker.

- [ ] Owner action (not automatable through the API): set the
      MISTRAL_API_KEY repository secret for the AI analysis workflow
      (NFR-8); until then the workflow fails explicitly on purpose.
- [ ] Verify the pipeline runs of this phase stay green on main
      (lint, analyse with its self-committed baselines, test with
      the page smoke); read the failure annotations if anything is
      red.
- [ ] Vendor FPDM (tmw/fpdm, MIT) with the fixes of the closed
      Dolibarr PR #41258 (PLAN.md, Phase 1).
- [ ] Disagreement detection between FPDM and the built-in engine,
      on-page LLM-instruction notification, syslog entry,
      PDFFORM_DUAL_ENGINE toggle (PLAN.md, Phase 2; the engine itself
      and its tests are done).
- [ ] Upload page and field listing (FR-1), mapping CRUD and
      generation page (FR-2, FR-3), the UI side of Phase 1.
- [ ] Owner action: check the module number 109000 is unused on the
      target Dolibarr instance.
