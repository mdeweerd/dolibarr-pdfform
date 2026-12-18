# TODO of dolibarr-pdfform

Steps in progress only. Update after each completed step, purge once
done: completed work lives in the git history and in the action log.
Anything not yet actionable goes to the issue tracker.

- [ ] Owner action (not automatable through the API): set the
      MISTRAL_API_KEY repository secret for the AI analysis workflow
      (NFR-8); until then the workflow fails explicitly on purpose.
- [ ] Vendor FPDM (tmw/fpdm, MIT) with the fixes of the closed
      Dolibarr PR #41258 (PLAN.md, Phase 1).
- [ ] Disagreement detection between FPDM and the built-in engine,
      on-page LLM-instruction notification, syslog entry,
      PDFFORM_DUAL_ENGINE toggle (PLAN.md, Phase 2; the engine itself
      and its tests are done).
- [ ] FR-6 extraction of values from an uploaded filled PDF, and the
      remaining Phase 1 polish (upload, field listing, document class,
      mapping CRUD and the generation page are done).
- [ ] Owner action: check the module number 109000 is unused on the
      target Dolibarr instance.
