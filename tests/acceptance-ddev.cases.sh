# Automatisierte DDEV-Abnahme der Fälle aus docs/manual-acceptance.md (flz_dpa)
# handle_case <ID> <DOC> <ADMIN_JAR> <USER_JAR>  ->  0 automatisiert, 2 manuell
handle_case() {
    local id="$1" doc="$2" admin_jar="$3" user_jar="$4"
    case "$id" in
        PILOT-01)
            acc_expect_contains "$id" "$user_jar" GET '/apps/flz_dpa/' '' 200 'id="flz-dpa-app"'
            acc_expect_contains "$id" "$user_jar" GET '/apps/flz_dpa/' '' 200 'Pilot'
            return 0 ;;
        PILOT-02)
            acc_expect_contains "$id" "$user_jar" GET '/apps/dashboard/' '' 200 'flz_dpa'
            return 0 ;;
        PILOT-03)
            acc_expect_status_quiet "$id" "$user_jar" GET '/custom_apps/flz_dpa/img/app.svg' '' 200 || acc_fail "$id" 'Icon 404'
            return 0 ;;
        PILOT-04|PILOT-05)
            if acc_generic_case flz_dpa "$id" "$doc" "$admin_jar" "$user_jar"; then return 0; fi
            ACC_MANUAL_REASON='Sprachumschaltung im Profil nötig – manuell'
            return 2 ;;
        *)
            if acc_generic_case flz_dpa "$id" "$doc" "$admin_jar" "$user_jar"; then return 0; fi
            ACC_MANUAL_REASON='kein automatisiertes Muster'
            return 2 ;;
    esac
}
