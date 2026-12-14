import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { api, setAccount, setNonce } from './api';
import { ME_KEY } from './me';

/** Switching account changes the X-RM-Account header; every cached answer belonged to the old account. */
export function useSwitchAccount() {
  const client = useQueryClient();
  const navigate = useNavigate();
  return (accountId: string) => {
    setAccount(accountId);
    client.removeQueries({ predicate: (query) => query.queryKey[0] !== ME_KEY[0] });
    void client.resetQueries({ queryKey: ME_KEY });
    navigate('/');
  };
}

export function useSignOut() {
  const client = useQueryClient();
  const navigate = useNavigate();
  return useMutation({
    mutationFn: () => api<void>('POST', 'auth/logout'),
    onSuccess: () => {
      setNonce('');
      setAccount(null);
      client.clear();
      navigate('/login', { replace: true });
    },
  });
}
