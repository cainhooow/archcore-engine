#!/bin/bash
# Situação de cada suíte da qualificação em andamento ou da última.
exec python3 "$(dirname "$0")/scheduler.py" status
