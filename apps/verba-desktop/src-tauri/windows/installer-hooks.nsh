!macro NSIS_HOOK_PREINSTALL
  ${If} $UpdateMode = 1
    StrCpy $R8 0
    verba_wait_for_exit:
      nsExec::ExecToStack 'cmd /c tasklist /FI "IMAGENAME eq ${MAINBINARYNAME}.exe" /NH /FO CSV'
      Pop $R7
      Pop $R6
      StrCpy $R6 $R6 1
      ${If} $R6 == '"'
      ${AndIf} $R8 < 40
        Sleep 250
        IntOp $R8 $R8 + 1
        Goto verba_wait_for_exit
      ${EndIf}
  ${EndIf}
!macroend
