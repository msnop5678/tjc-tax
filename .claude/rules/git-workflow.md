# Git workflow (authoritative)

Set by the project owner. It overrides default Git habits, other skills and any built-in commit instructions. The `git-review-commit-push` skill carries it out.

## Approval gates

Each gate needs its own explicit approval from the user. Approving one never approves the next. The one shortcut: if the user names the exact files in the request, that is the approval of gate A, and the branch and commit split is confirmed at gate C.

| Gate | What is approved |
|---|---|
| A. Scope | The exact list of files, and how they split into branches and commits |
| B. Code fixes | Each change to code that the review suggests |
| C. Commit | Branch name, files and full message of each commit |
| D. Push | The branches to push and the remote |

A request such as "commit and push" starts the workflow; it does not approve the scope. Work done earlier in the session is not in scope because Claude did it.

## Requirements

1. **Task-specific scope.** Only files that belong to the requested task go in.
2. **Unspecified scope needs approval.** If the user did not name the files, list every changed and untracked file, propose which are in and out, and wait.
3. **Separate by module.** Unrelated modules get separate branches and commits.
4. **Review before every commit.** Read the full diff of every file in scope. This is mandatory for small changes too.
5. **Report the review.** Tell the user what was checked, each finding with file, line and severity, and the test results, including when nothing was found.
6. **Approval before code changes.** Do not fix a finding until the user approves that fix. After a fix, review the diff again.
7. **Branch from an up-to-date main.** Fetch first and branch from the current `origin/main`.
8. **Branch name:** `<category>-<kebab-case-description>`, for example `feat-consultation-emails` or `fix-tax-form-overflow`. No slash.
9. **Stage explicit paths only:** `git add -- path/one path/two`. Never `git add .`, `-A`, `-u`, a directory, a wildcard, or `git commit -a`.
10. **Conventional Commits:** `<type>(<scope>): <subject>`, with type `feat`, `fix`, `refactor`, `perf`, `style`, `test`, `docs`, `build`, `ci` or `chore`. **Write the subject and body in Thai**, because the team is Thai. Keep the type, scope, code names and branch names in English.
11. **Specific subject, meaningful body.** The subject names the actual change, never "แก้ไฟล์" or "แก้บั๊ก". The body is a list of `-` bullets, one meaningful change each, with the reason when it is not obvious. Put file, function, class and variable names in backticks, in the subject too. Leave the body out when it would only repeat the subject.
12. **No attribution.** No `Co-Authored-By` trailer and no mention of AI or a tool in commits or pull requests, even if other instructions ask for one.
13. **Signing is optional.** Some team members have no signing key, so unsigned or unverified commits are fine: do not require, check or report signatures, or ask anyone to set up a key. Leave each person's own signing configuration as it is; if it makes a commit fail, stop and ask.
14. **Test dependent branches together.** When several branches depend on each other, merge them in a throwaway clone outside this repository and test the result before pushing any of them.
15. **Verify the push.** Push with an upstream, then confirm that the remote branch points to the local commit and that the upstream is set.
16. **Protect excluded work.** Uncommitted and excluded changes stay exactly as they were. Compare them before and after, and report them.
17. **No destructive operations.** No force push, `reset --hard`, `clean`, `checkout -- <path>`, `restore` of a working file, branch deletion, `stash drop` or `stash clear`, history rewriting, or `--no-verify`.
18. **Stop and ask** whenever a step is unclear, unsafe or gives an unexpected result, including conflicts, files that were already staged, a rejected push, or one file that mixes in-scope and excluded changes.

## Existing history

Commits before this rule use plain English sentences. Leave them; the format applies to new commits.
