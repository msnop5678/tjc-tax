---
name: git-review-commit-push
description: Use when the user asks to commit, push, create a branch, prepare a pull request or upload work to GitHub in this repository, including short requests such as "commit", "push ขึ้นเลย" or "สร้าง branch".
---

# Review, commit and push

Carries out `.claude/rules/git-workflow.md`, which is authoritative. Read it first if it is not in context.

**Four separate approvals: scope, code fixes, commit, push.** End your turn at each gate and wait. An approval covers only what you listed. "Commit and push it" starts this process; it does not approve the scope, even when the changes are your own.

## 1. Inspect (read-only)

```bash
git status -sb
git -c core.quotepath=false status --short
git diff --stat
git diff --cached --stat
git log -5 --oneline
```

If anything is already staged, a merge or rebase is in progress, or HEAD is detached, stop and ask.

## 2. Gate A: scope

If the user named the exact files in this request, that approves the scope: restate the list and continue. Otherwise show this and wait:

```
In scope:     <file> - why it belongs to this task
Left out:     <file> - why (stays uncommitted)
Branches:     <category>-<description>: <files>
```

Every changed or untracked file appears in one of the two lists. If one file mixes in-scope and other work, stop and ask: explicit-path staging cannot split it.

Record the excluded work so it can be compared at the end:

```bash
git diff -- <excluded tracked paths> | git hash-object --stdin
git hash-object -- <excluded untracked paths>
```

## 3. Review and report

Use the `review-changes` skill on the files in scope, then give its report to the user, including when nothing was found.

## 4. Gate B: fixes

Skip if there are no findings to fix. List each proposed fix and wait. Apply only the approved ones, then repeat step 3.

## 5. Gate C: commit

Show the branch, files and complete message of each commit, then wait. The subject and body are in Thai; the type, scope and code names stay in English. The body is `-` bullets, with code names in backticks.

```
feat(consultations): ส่งอีเมลแจ้งลูกค้าเมื่อนักบัญชีรับนัด

- ส่งอีเมลผ่าน `Notify` เมื่อสถานะเปลี่ยนเป็น `payment_pending`
- แก้ปัญหาที่ลูกค้าต้องเปิดหน้าเว็บดูเองจึงจะรู้ว่าชำระเงินได้แล้ว
```

After approval:

```bash
git fetch origin
git switch --no-track -c <category>-<description> origin/main
git add -- <path> <path>
git diff --cached --name-only        # must equal the approved list
git commit -F <message file outside the repo>
git log -1 --format='%h %an%n%B'
git show --stat --format= HEAD
```

- If the current branch already holds this task's commits, ask whether to continue on it.
- If `git switch` refuses because of local changes, stop and ask. Do not stash or discard.
- If the staged list differs from the approved list, stop before committing.
- Save the message file as UTF-8 without BOM, and check that the Thai text reads correctly in `git log`.
- No attribution trailers. Do not bypass hooks. Commits do not need to be signed.

## 6. Several dependent branches

Before any push, merge them in a throwaway clone outside the repository:

```bash
git clone --no-hardlinks <repo> <temp dir>
cd <temp dir>
git switch --detach origin/<first-branch>
git merge --no-edit origin/<next-branch>
```

Run the relevant checks there. The clone has no `config/local.php`; do not copy it. A test that needs the database reads the `DB_*` environment variables; ask the user for the values if the defaults do not connect. Never push from the clone. Report a conflict or failure instead of resolving it silently.

## 7. Gate D: push

Show the branches, their commits (`git log --oneline origin/main..<branch>`) and the remote, then wait.

```bash
git push -u origin <branch>
git fetch origin
git rev-parse <branch> origin/<branch>             # must match
git rev-parse --abbrev-ref <branch>@{upstream}     # must be origin/<branch>
```

If the push is rejected, stop and ask. Never force it.

## 8. Final report

- Branch, commit hash and files, and the pull request link if GitHub printed one.
- Checks run and their results.
- Excluded files, with confirmation that the hashes from step 2 still match.
- Anything skipped or not verified.

## Stop if you are thinking

| Thought | Do this |
|---|---|
| "They said push, so everything goes up" | Gate A |
| "I made this change, so it belongs here" | Gate A |
| "They approved the commit, so I can push" | Gate D |
| "It is a one-line fix, I'll just make it" | Gate B |
| "I'll stash to get past this" | Stop and ask |
