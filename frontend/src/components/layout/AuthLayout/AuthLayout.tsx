import React from "react";
import { Box, Card, Container, Typography } from "@mui/material";

type AuthLayoutProps = {
  title: string;
  subtitle?: string;
  children: React.ReactNode;
};

/** Centered card with the TBM logo, shared by the login and password-reset pages. */
export const AuthLayout = ({
  title,
  subtitle,
  children,
}: AuthLayoutProps): React.ReactElement => (
  <Box
    component="main"
    sx={{
      backgroundColor: "background.default",
      display: "flex",
      flexDirection: "column",
      minHeight: "100vh",
    }}
  >
    <Container
      maxWidth="sm"
      sx={{
        py: {
          xs: "60px",
          md: "120px",
        },
      }}
    >
      <Card elevation={16} sx={{ p: 4 }}>
        <Box
          sx={{
            alignItems: "center",
            display: "flex",
            flexDirection: "column",
            justifyContent: "center",
          }}
        >
          <img
            style={{ width: "200px", marginBottom: "20px" }}
            src="/logo_tbm_azzurro.png"
            alt="Logo"
          />
          <Typography variant="h4">{title}</Typography>
          {subtitle && (
            <Typography
              color="textSecondary"
              sx={{ mt: 1, textAlign: "center" }}
              variant="body2"
            >
              {subtitle}
            </Typography>
          )}
        </Box>
        <Box
          sx={{
            flexGrow: 1,
            mt: 3,
          }}
        >
          {children}
        </Box>
      </Card>
    </Container>
  </Box>
);

export default AuthLayout;
