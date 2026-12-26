#!/bin/sh
# Task worktrees receive `vendor` as a symlink to the main checkout. Composer resolves the real path, so the autoloader
# would load the application classes of the main checkout instead of this one. Replace the link with a copy.
if [ -L vendor ]; then
    source_dir=$(cd vendor && pwd -P) && rm vendor && { cp -Rc "$source_dir" vendor 2>/dev/null || cp -R "$source_dir" vendor; }
fi
